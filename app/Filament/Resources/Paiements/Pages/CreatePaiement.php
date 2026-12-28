<?php

namespace App\Filament\Resources\Paiements\Pages;

use App\Filament\Resources\Paiements\PaiementResource;
use App\Models\Paiement;
use App\Services\PreuvePaiement;
use App\Services\Rapprochement;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePaiement extends CreateRecord
{
    protected static string $resource = PaiementResource::class;

    protected static bool $canCreateAnother = false;

    /** Un paiement saisi à la main passe par le même contrôle que l'import (année, taux, montant). */
    protected function handleRecordCreation(array $data): Model
    {
        $preuve = $data['preuve'] ?? null;
        unset($data['preuve']);

        try {
            // Tout ou rien : si la preuve est refusée (type, doublon…), le paiement n'est pas créé.
            return DB::transaction(function () use ($data, $preuve) {
                $paiement = Paiement::create($data + ['source' => 'saisie', 'statut_rapprochement' => 'non_rapproche']);
                $paiement = app(Rapprochement::class)->traiter($paiement);
                if ($preuve instanceof UploadedFile) {
                    app(PreuvePaiement::class)->joindre($paiement, $preuve, auth()->user());
                }

                return $paiement;
            });
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
