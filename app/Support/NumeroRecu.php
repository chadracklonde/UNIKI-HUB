<?php

namespace App\Support;

use App\Models\Paiement;
use App\Models\Parametre;

/**
 * Numéro du reçu officiel (F4.4). Le format définitif est « à confirmer » : le numéro est stable, dérivé de
 * l'identifiant du paiement (6 chiffres minimum), précédé d'un préfixe que le super administrateur règle dans
 * Réglages → « recu_officiel_prefixe » (vide tant que non décidé). Exemple : préfixe « UK-R- » → « UK-R-000123 ».
 */
class NumeroRecu
{
    public const CLE_PREFIXE = 'recu_officiel_prefixe';

    public static function pour(Paiement $paiement): string
    {
        return trim((string) Parametre::lire(self::CLE_PREFIXE, '')).str_pad((string) $paiement->id, 6, '0', STR_PAD_LEFT);
    }
}
