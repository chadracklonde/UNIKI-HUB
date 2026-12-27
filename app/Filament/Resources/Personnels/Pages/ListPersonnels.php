<?php

namespace App\Filament\Resources\Personnels\Pages;

use App\Exports\ExportPersonnel;
use App\Filament\Resources\Personnels\PersonnelResource;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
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
            CreateAction::make()->label('Ajouter un membre du personnel'),
        ];
    }
}
