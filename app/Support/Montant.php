<?php

namespace App\Support;

use App\Models\Devise;

/**
 * Montants d'argent en centimes (entiers) : aucun calcul en virgule flottante.
 * Les taux (4 décimales) sont lus comme des entiers « dix-millièmes ».
 */
class Montant
{
    public static function enCentimes(string|int|float|null $valeur): int
    {
        return (int) round(((float) $valeur) * 100);
    }

    /** Conversion vers la devise de référence, arrondie à 0,5 centime près vers le haut. */
    public static function convertir(int $centimes, string|float $taux): int
    {
        $t = (int) round(((float) $taux) * 10000);

        return intdiv($centimes * $t * 2 + 10000, 20000);
    }

    public static function formater(int $centimes, string $devise = 'USD'): string
    {
        $signe = $centimes < 0 ? '-' : '';
        $abs = abs($centimes);

        return $signe.number_format(intdiv($abs, 100) + ($abs % 100) / 100, 2, ',', ' ').' '.$devise;
    }

    /** Devise de référence du reste à payer (USD d'après le cahier des charges). */
    public static function deviseReference(): string
    {
        return Devise::where('reference', true)->value('code') ?? 'USD';
    }
}
