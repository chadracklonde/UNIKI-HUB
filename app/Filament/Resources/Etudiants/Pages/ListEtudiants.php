<?php

namespace App\Filament\Resources\Etudiants\Pages;

use App\Filament\Resources\Etudiants\EtudiantResource;
use App\Imports\ImportEtudiants;
use App\Models\AnneeAcademique;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListEtudiants extends ListRecords
{
    protected static string $resource = EtudiantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importer')
                ->label('Importer (Excel)')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalHeading('Importer une liste d\'étudiants')
                ->modalDescription('Première ligne = en-têtes : matricule (facultatif si un format est défini), nom, postnom, prenom, sexe (M/F), date_naissance (JJ/MM/AAAA), lieu_naissance, province_origine, telephone, email, faculte (sigle ou nom), departement (facultatif), auditoire. Les doublons sont ignorés, jamais écrasés.')
                ->modalSubmitActionLabel('Importer')
                ->schema([
                    Select::make('annee_academique_id')
                        ->label('Année académique des inscriptions')
                        ->options(fn () => AnneeAcademique::where('cloturee', false)->orderByDesc('debut')->pluck('libelle', 'id'))
                        ->default(fn () => AnneeAcademique::where('en_cours', true)->value('id'))
                        ->required(),
                    FileUpload::make('fichier')
                        ->label('Fichier Excel ou CSV')
                        ->disk('local')
                        ->directory('imports-temporaires')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'text/csv',
                            'text/plain',
                        ])
                        ->maxSize(5120)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $chemin = Storage::disk('local')->path($data['fichier']);
                    $import = new ImportEtudiants(AnneeAcademique::findOrFail($data['annee_academique_id']));

                    try {
                        Excel::import($import, $chemin);
                    } catch (\Throwable $e) {
                        Notification::make()->title('Fichier illisible')->body('Vérifiez le format et les en-têtes du fichier.')->danger()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['fichier']); // pas de liste d'étudiants qui traîne sur le serveur
                    }

                    $lignes = collect($import->erreurs)->map(fn ($m, $n) => "Ligne {$n} : {$m}")
                        ->merge(collect($import->doublons)->map(fn ($m, $n) => "Ligne {$n} (ignorée) : {$m}"))
                        ->take(15)->implode("\n");

                    Notification::make()
                        ->title("Import terminé : {$import->crees} créé(s), ".count($import->doublons).' doublon(s) ignoré(s), '.count($import->erreurs).' erreur(s)')
                        ->body($lignes ?: null)
                        ->color(count($import->erreurs) ? 'warning' : 'success')
                        ->persistent()
                        ->send();
                }),
            CreateAction::make()->label('Ajouter un étudiant'),
        ];
    }
}
