<?php

namespace App\Support;

use App\Models\Paiement;
use App\Models\Parametre;

/**
 * Numéro du reçu officiel (F4.4) : stable, dérivé de l'identifiant du paiement (6 chiffres minimum), précédé du
 * préfixe du réglage « recu_officiel_prefixe » (« UNIKI- » à la création, modifiable par le super administrateur
 * dans Réglages). Exemple : « UNIKI-000123 ».
 */
class NumeroRecu
{
    public const CLE_PREFIXE = 'recu_officiel_prefixe';

    public static function pour(Paiement $paiement): string
    {
        return trim((string) Parametre::lire(self::CLE_PREFIXE, '')).str_pad((string) $paiement->id, 6, '0', STR_PAD_LEFT);
    }
}
