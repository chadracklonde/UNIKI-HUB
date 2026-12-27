<?php

namespace App\Models\Concerns;

use App\Models\AnneeAcademique;
use RuntimeException;

/**
 * Interdit de créer, modifier ou supprimer un enregistrement lié à une année clôturée :
 * les années passées gardent leurs montants d'origine.
 */
trait VerrouilleParAnnee
{
    abstract public function anneeAcademiqueLiee(): ?AnneeAcademique;

    public static function bootVerrouilleParAnnee(): void
    {
        $verifier = function ($modele) {
            $annee = $modele->anneeAcademiqueLiee();
            if ($annee && $annee->cloturee) {
                throw new RuntimeException("L'année {$annee->libelle} est clôturée : créez un nouveau frais pour l'année suivante.");
            }
        };

        static::creating($verifier);
        static::updating($verifier);
        static::deleting($verifier);
    }
}
