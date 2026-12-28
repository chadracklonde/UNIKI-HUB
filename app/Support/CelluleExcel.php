<?php

namespace App\Support;

/** Empêche qu'un texte saisi (nom, fonction…) soit interprété comme une formule quand on ouvre un export dans Excel. */
class CelluleExcel
{
    public static function neutraliser(mixed $valeur): mixed
    {
        if (is_string($valeur) && $valeur !== '' && str_contains("=+-@\t\r", $valeur[0])) {
            return "'".$valeur;
        }

        return $valeur;
    }

    /** @param array<int, mixed> $ligne */
    public static function ligne(array $ligne): array
    {
        return array_map(fn ($v) => self::neutraliser($v), $ligne);
    }
}
