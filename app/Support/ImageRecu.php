<?php

namespace App\Support;

/**
 * Réduit la photo d'un reçu avec GD (extension déjà présente) : côté le plus long ramené à 1 600 px, ré-encodée
 * en JPEG. Une ré-encodage supprime aussi les métadonnées (position GPS, appareil) et tout contenu caché dans le fichier.
 * Les photos de plus de 16 millions de pixels ne sont pas décodées (mémoire limitée de l'hébergement mutualisé) :
 * elles sont conservées telles quelles, après vérification du type réel.
 */
class ImageRecu
{
    public const COTE_MAX = 1600;

    public const QUALITE_JPEG = 80;

    public const PIXELS_MAX = 16_000_000;

    /** @return string|null les octets JPEG, ou null si l'image est trop grande pour être décodée ici (à garder telle quelle) */
    public static function reduire(string $contenu): ?string
    {
        $infos = @getimagesizefromstring($contenu);
        if ($infos === false || $infos[0] < 1 || $infos[1] < 1) {
            throw new \DomainException("Ce fichier n'est pas une image lisible.");
        }
        [$largeur, $hauteur] = $infos;
        if ($largeur * $hauteur > self::PIXELS_MAX || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = @imagecreatefromstring($contenu);
        if ($source === false) {
            throw new \DomainException("Ce fichier n'est pas une image lisible.");
        }

        $source = self::redresser($source, $contenu, $infos[2] ?? null);

        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $plusLong = max($largeur, $hauteur);
        if ($plusLong > self::COTE_MAX) {
            $facteur = self::COTE_MAX / $plusLong;
            $source = imagescale($source, max(1, (int) round($largeur * $facteur)), max(1, (int) round($hauteur * $facteur)), IMG_BICUBIC);
        }

        // Fond blanc : une capture PNG transparente ne doit pas devenir noire en JPEG.
        $fond = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
        imagecopy($fond, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($fond, null, self::QUALITE_JPEG);
        $octets = (string) ob_get_clean();

        return $octets !== '' ? $octets : null;
    }

    /** Applique l'orientation EXIF des photos de téléphone (sinon elles s'afficheraient couchées une fois les métadonnées retirées). */
    private static function redresser(\GdImage $image, string $contenu, ?int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }
        $flux = fopen('php://memory', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);
        $exif = @exif_read_data($flux);
        fclose($flux);

        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };

        return $angle !== 0 ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
