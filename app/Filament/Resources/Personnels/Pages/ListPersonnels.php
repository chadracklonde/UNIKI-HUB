<?php

namespace App\Filament\Resources\Personnels\Pages;

use App\Exports\ExportPersonnel;
use App\Exports\ModeleImportPersonnel;
use App\Filament\Resources\Personnels\PersonnelResource;
use App\Imports\ImportPersonnel;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListPersonnels extends ListRecords
{
    protected static string $resource = PersonnelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exporter')
                ->label('Exporter (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->modalHeading('Exporter la liste du personnel')
                ->modalDescription(fn () => PersonnelResource::voitToutLePersonnel()
                    ? 'Choisissez un service, ou laissez vide pour la liste générale.'
                    : 'La liste de votre service sera exportée.')
                ->modalSubmitActionLabel('Télécharger')
                ->schema(fn () => PersonnelResource::voitToutLePersonnel() ? [
                    Select::make('service_id')->label('Service')->placeholder('Tous les services')
                        ->options(fn () => Service::orderBy('nom')->pluck('nom', 'id')),
                ] : [])
                ->action(function (array $data) {
                    // Le périmètre vient de la requête de l'écran : un chef de service ne sort jamais d'un autre service.
                    $requete = PersonnelResource::getEloquentQuery()
                        ->when($data['service_id'] ?? null, fn ($q, $s) => $q->where('service_id', $s));

                    return Excel::download(new ExportPersonnel($requete), 'personnel-'.now()->format('Y-m-d').'.xlsx');
                }),
            Action::make('modele')
                ->label('Modèle de fichier')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => PersonnelResource::peutEcrire())
                ->action(fn () => PersonnelResource::peutEcrire()
                    ? Excel::download(new ModeleImportPersonnel, 'modele-import-personnel.xlsx')
                    : abort(403)),
            Action::make('importer')
                ->label('Importer (Excel)')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn () => PersonnelResource::peutEcrire())
                ->modalHeading('Importer une liste de personnel')
                ->modalDescription('Première ligne = en-têtes : matricule (facultatif si un format est défini), nom, postnom, prenom, sexe (M/F), date_naissance (JJ/MM/AAAA, obligatoire), telephone, email, categorie, grade, fonction, statut, date_entree, service, faculte. Au moins un service ou une faculté par ligne. Catégorie, service, faculté et statut doivent exister dans le paramétrage. Les doublons sont ignorés, jamais écrasés. '.ImportPersonnel::MAX_LIGNES.' lignes et 2 Mo au plus.')
                ->modalSubmitActionLabel('Importer')
                ->schema([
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
                        ->maxSize(2048)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $chemin = Storage::disk('local')->path($data['fichier']);

                    try {
                        abort_unless(PersonnelResource::peutEcrire(), 403);
                        $import = new ImportPersonnel;
                        Excel::import($import, $chemin);
                    } catch (\Throwable $e) {
                        Notification::make()->title('Fichier illisible')->body('Vérifiez le format et les en-têtes du fichier.')->danger()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['fichier']); // pas de liste du personnel qui traîne sur le serveur
                    }

                    $lignes = collect($import->erreurs)->map(fn ($m, $n) => ($n === 1 ? 'Fichier : ' : "Ligne {$n} : ").$m)
                        ->merge(collect($import->doublons)->map(fn ($m, $n) => "Ligne {$n} (ignorée) : {$m}"))
                        ->take(15)->implode("\n");

                    Notification::make()
                        ->title("Import terminé : {$import->crees} créé(s), ".count($import->doublons).' doublon(s) ignoré(s), '.count($import->erreurs).' erreur(s)')
                        ->body($lignes ?: null)
                        ->color(count($import->erreurs) ? 'warning' : 'success')
                        ->persistent()
                        ->send();
                }),
            CreateAction::make()->label('Ajouter un membre du personnel'),
        ];
    }
}
