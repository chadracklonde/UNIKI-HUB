<?php

namespace App\Filament\Resources\Paiements\Pages;

use App\Filament\Resources\Paiements\PaiementResource;
use App\Models\Paiement;
use App\Services\Rapprochement;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePaiement extends CreateRecord
{
    protected static string $resource = PaiementResource::class;

    protected static bool $canCreateAnother = false;

    /** Un paiement saisi à la main passe par le même contrôle que l'import (année, taux, montant). */
    protected function handleRecordCreation(array $data): Model
    {
        $paiement = Paiement::create($data + ['source' => 'saisie', 'statut_rapprochement' => 'non_rapproche']);

        return app(Rapprochement::class)->traiter($paiement);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
