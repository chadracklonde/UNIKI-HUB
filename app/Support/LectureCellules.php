<?php

namespace App\Support;

use Carbon\Carbon;
use DomainException;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/** Lecture tolérante des cellules d'un fichier Excel ou CSV (dates et montants). */
class LectureCellules
{
    public static function date(mixed $valeur, string $nom = 'Date'): Carbon
    {
        if (blank($valeur)) {
            throw new DomainException("{$nom} manquante.");
        }
        if (is_numeric($valeur)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $valeur))->startOfDay();
        }
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, (string) $valeur);
                if ($date && $date->format($format) === (string) $valeur) {
                    return $date;
                }
            } catch (Throwable) {
            }
        }

        throw new DomainException("{$nom} « {$valeur} » invalide (JJ/MM/AAAA attendu).");
    }

    /** Montant strictement positif ; accepte « 1250.50 », « 1 250,50 » ou un nombre Excel. Retourne une chaîne à 2 décimales. */
    public static function montant(mixed $valeur): string
    {
        if (blank($valeur)) {
            throw new DomainException('Montant manquant.');
        }
        $texte = is_string($valeur) ? str_replace([' ', "\u{00A0}"], '', $valeur) : (string) $valeur;
        if (substr_count($texte, ',') === 1 && ! str_contains($texte, '.')) {
            $texte = str_replace(',', '.', $texte);
        }
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $texte) || (float) $texte <= 0) {
            throw new DomainException("Montant « {$valeur} » invalide (nombre positif à 2 décimales au plus).");
        }

        return number_format((float) $texte, 2, '.', '');
    }
}
