<?php

namespace App\Filament\Resources\ImportsBanque\Pages;

use App\Filament\Resources\ImportsBanque\ImportBanqueResource;
use App\Imports\ImportPaiements;
use App\Models\ImportBanque;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListImportsBanque extends ListRecords
{
    protected static string $resource = ImportBanqueResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importer')
                ->label('Importer des paiements')
                ->icon('heroicon-o-arrow-up-tray')
                ->modalHeading('Importer les paiements de la banque')
                ->modalDescription('Première ligne = en-têtes : matricule ou reference_recu, montant, devise, date_paiement (JJ/MM/AAAA), reference_banque. Les doublons (même référence banque) sont ignorés, jamais écrasés. Le fichier est supprimé du serveur après traitement.')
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
                        ->maxSize(5120)
                        ->storeFileNamesIn('nom_fichier')
                        ->required(),
                ])
                ->action(function (array $data) {
                    $chemin = Storage::disk('local')->path($data['fichier']);
                    $nom = (string) ($data['nom_fichier'] ?? basename($data['fichier']));
                    $historique = ImportBanque::create(['fichier' => $nom, 'importe_par' => auth()->id(), 'importe_le' => now()]);
                    $import = new ImportPaiements($historique);

                    try {
                        DB::transaction(fn () => Excel::import($import, $chemin));
                    } catch (\Throwable $e) {
                        $historique->update(['lignes_erreurs' => 1, 'rapport' => 'Fichier illisible : vérifiez le format et les en-têtes.']);
                        Notification::make()->title('Fichier illisible')->body('Vérifiez le format et les en-têtes du fichier.')->danger()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['fichier']); // pas de données bancaires qui traînent sur le serveur
                    }

                    $historique->update([
                        'lignes_total' => $import->total(),
                        'lignes_rapprochees' => $import->rapproches,
                        'lignes_en_ecart' => $import->ecarts,
                        'lignes_doublons' => count($import->doublons),
                        'lignes_erreurs' => count($import->erreurs),
                        'rapport' => $import->rapport() ?: null,
                    ]);

                    Notification::make()
                        ->title("Import terminé : {$import->crees} paiement(s) créé(s) dont {$import->rapproches} rapproché(s) et {$import->ecarts} en écart ; ".count($import->doublons).' doublon(s) ignoré(s), '.count($import->erreurs).' erreur(s)')
                        ->body(collect(explode("\n", $import->rapport()))->filter()->take(15)->implode("\n") ?: null)
                        ->color($import->ecarts || $import->erreurs ? 'warning' : 'success')
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
