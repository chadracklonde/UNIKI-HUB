<?php

namespace App\Support;

use App\Models\Etudiant;
use App\Models\Parametre;

/**
 * Génère un matricule étudiant d'après le format défini par le super administrateur
 * (réglage « matricule_etudiant_format »). Le format n'est pas imposé par le code.
 *
 * Éléments reconnus : {ANNEE} (année de début de l'année académique), {SIGLE} (sigle de la
 * faculté), {SEQ:n} (compteur sur n chiffres, qui repart de 1 pour chaque préfixe identique).
 * Exemple : « {SIGLE}-{ANNEE}-{SEQ:4} » donne « DR-2026-0001 ».
 */
class Matricule
{
    public static function format(): ?string
    {
        $f = Parametre::lire('matricule_etudiant_format');

        return filled($f) ? trim($f) : null;
    }

    public static function formatValide(string $format): bool
    {
        return (bool) preg_match('/\{SEQ:\d+\}/', $format);
    }

    /** Retourne null si aucun format n'est défini (le matricule doit alors être saisi). */
    public static function generer(?string $sigleFaculte = null, ?int $annee = null): ?string
    {
        $format = self::format();
        if (! $format || ! self::formatValide($format)) {
            return null;
        }

        $base = str_replace(['{SIGLE}', '{ANNEE}'], [(string) $sigleFaculte, (string) $annee], $format);
        [$prefixe, $suffixe] = preg_split('/\{SEQ:\d+\}/', $base, 2) + ['', ''];
        preg_match('/\{SEQ:(\d+)\}/', $base, $m);
        $largeur = (int) $m[1];

        $dernier = Etudiant::withTrashed()
            ->where('matricule', 'like', $prefixe.'%'.$suffixe)
            ->pluck('matricule')
            ->map(fn ($mat) => (int) substr($mat, strlen($prefixe), strlen($mat) - strlen($prefixe) - strlen($suffixe)))
            ->max() ?? 0;

        return $prefixe.str_pad((string) ($dernier + 1), $largeur, '0', STR_PAD_LEFT).$suffixe;
    }
}
