<?php

namespace App\Models\Concerns;

use RuntimeException;

/** Pas de suppression physique (traçabilité) : on annule ou on change le statut. */
trait SansSuppression
{
    public static function bootSansSuppression(): void
    {
        static::deleting(function () {
            throw new RuntimeException('Suppression interdite : annulez plutôt cet enregistrement (traçabilité).');
        });
    }
}
