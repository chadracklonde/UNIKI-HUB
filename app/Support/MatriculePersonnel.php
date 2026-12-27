<?php

namespace App\Support;

use App\Models\CategoriePersonnel;
use App\Models\Parametre;
use App\Models\Personnel;

/**
 * Génère un matricule du personnel d'après le format défini par le super administrateur
 * (réglage « matricule_personnel_format »). Le format n'est pas imposé par le code.
 *
 * Éléments reconnus : {PREFIXE} (préfixe de la catégorie, décidé), {ANNEE} (année d'entrée,
 * sinon année en cours), {SEQ:n} (compteur sur n chiffres, qui repart de 1 pour chaque début
 * identique). Exemple : « {PREFIXE}-{SEQ:4} » donne « ENS-0001 ».
 * Sans format valide (qui contient {SEQ:n}), le matricule se saisit à la main.
 */
class MatriculePersonnel
{
    public static function format(): ?string
    {
        $f = Parametre::lire('matricule_personnel_format');

        return filled($f) ? trim($f) : null;
    }

    public static function formatValide(string $format): bool
    {
        return (bool) preg_match('/\{SEQ:\d+\}/', $format);
    }

    /** Retourne null si aucun format valide n'est défini (le matricule doit alors être saisi). */
    public static function generer(CategoriePersonnel $categorie, ?int $annee = null): ?string
    {
        $format = self::format();
        if (! $format || ! self::formatValide($format)) {
            return null;
        }

        $base = str_replace(['{PREFIXE}', '{ANNEE}'], [$categorie->prefixe_matricule, (string) ($annee ?: now()->year)], $format);
        [$debut, $fin] = preg_split('/\{SEQ:\d+\}/', $base, 2) + ['', ''];
        preg_match('/\{SEQ:(\d+)\}/', $base, $m);
        $largeur = (int) $m[1];

        $dernier = Personnel::withTrashed()
            ->whereRaw("matricule like ? escape '!'", [self::echapper($debut).'%'.self::echapper($fin)])
            ->pluck('matricule')
            ->map(fn ($mat) => substr($mat, strlen($debut), strlen($mat) - strlen($debut) - strlen($fin)))
            ->filter(fn ($n) => ctype_digit($n))
            ->map(fn ($n) => (int) $n)
            ->max() ?? 0;

        return $debut.str_pad((string) ($dernier + 1), $largeur, '0', STR_PAD_LEFT).$fin;
    }

    private static function echapper(string $s): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
    }
}
