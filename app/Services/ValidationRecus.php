<?php

namespace App\Services;

use App\Models\Recu;
use App\Models\User;
use DomainException;

/** Validation et rejet des reçus par le service de contrôle. Un reçu décidé n'est plus modifiable. */
class ValidationRecus
{
    public function valider(Recu $recu, User $par): Recu
    {
        $this->verifier($recu, $par);
        $recu->update(['statut' => 'valide', 'motif_rejet' => null, 'valide_par' => $par->id, 'valide_le' => now()]);

        return $recu;
    }

    public function rejeter(Recu $recu, User $par, string $motif): Recu
    {
        $this->verifier($recu, $par);
        if (blank(trim($motif))) {
            throw new DomainException('Le motif du rejet est obligatoire.');
        }
        $recu->update(['statut' => 'rejete', 'motif_rejet' => trim($motif), 'valide_par' => $par->id, 'valide_le' => now()]);

        return $recu;
    }

    private function verifier(Recu $recu, User $par): void
    {
        if (! $par->hasAnyRole(['super_admin', 'controle_recus'])) {
            throw new DomainException('Action réservée au service de contrôle des reçus.');
        }
        if ($recu->statut !== 'en_attente') {
            throw new DomainException('Ce reçu a déjà été traité.');
        }
    }
}
