<?php

namespace App\Filament\Resources\Ecarts\Pages;

use App\Filament\Resources\Ecarts\EcartResource;
use App\Filament\Resources\Recus\RecuResource;
use App\Models\Recu;
use App\Services\Rapprochement;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListEcarts extends ListRecords
{
    protected static string $resource = EcartResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reevaluer_tout')->label('Réévaluer tous les écarts')->icon('heroicon-o-arrow-path')->color('gray')
                ->requiresConfirmation()
                ->modalDescription('À utiliser après avoir saisi un taux de change manquant ou ajouté un étudiant.')
                ->action(function () {
                    $n = app(Rapprochement::class)->reevaluerEcarts();
                    Notification::make()->title("{$n} paiement(s) rapproché(s)")->success()->send();
                }),
            Action::make('recus_sans_paiement')
                ->label('Reçus sans paiement ('.Recu::sansPaiement()->count().')')
                ->icon('heroicon-o-document-magnifying-glass')->color('warning')
                ->url(RecuResource::getUrl('index', ['tableFilters' => ['sans_paiement' => ['isActive' => true]]])),
        ];
    }
}
