<?php

namespace App\Services;

use App\Models\Paiement;
use App\Models\Recu;
use App\Models\User;
use App\Support\ImageRecu;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Preuve (photo ou scan) jointe à un paiement saisi à la main par le service de contrôle des reçus.
 *
 * Mêmes garanties que le dépôt de l'étudiant (DepotRecu) : type lu dans le CONTENU (JPEG, PNG, WebP, PDF), 5 Mo au plus,
 * nom aléatoire, disque privé (jamais public/), images réduites à 1 600 px avec métadonnées retirées (ImageRecu),
 * doublon de fichier refusé par empreinte SHA-256. La preuve crée un reçu lié au paiement, déjà « validé » par
 * l'utilisateur qui saisit, et l'action est journalisée.
 */
class PreuvePaiement
{
    /** Joint la preuve : crée le reçu validé lié au paiement. @throws DomainException si le fichier ou l'utilisateur est refusé */
    public function joindre(Paiement $paiement, UploadedFile $fichier, User $par): Recu
    {
        if (! $par->actif || ! $par->hasAnyRole(['super_admin', 'controle_recus'])) {
            throw new DomainException('Action réservée au service de contrôle des reçus.');
        }
        if (! $paiement->etudiant_id) {
            throw new DomainException("La preuve doit être rattachée à un étudiant : choisissez l'étudiant du paiement.");
        }

        $contenu = @file_get_contents($fichier->getRealPath());
        if ($contenu === false || $contenu === '') {
            throw new DomainException('Le fichier est vide ou illisible.');
        }
        if (strlen($contenu) > DepotRecu::TAILLE_MAX_KO * 1024) {
            throw new DomainException('Le fichier dépasse '.(DepotRecu::TAILLE_MAX_KO / 1024).' Mo.');
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenu);
        if (! isset(DepotRecu::TYPES[$type])) {
            throw new DomainException('Type de fichier non accepté : joignez une photo (JPEG, PNG, WebP) ou un PDF.');
        }

        $empreinte = hash('sha256', $contenu);
        $octets = $contenu;
        $extension = DepotRecu::TYPES[$type];
        if (str_starts_with($type, 'image/')) {
            $reduit = ImageRecu::reduire($contenu);
            if ($reduit !== null) {
                [$octets, $extension] = [$reduit, 'jpg'];
            }
        }

        $chemin = Recu::DOSSIER.'/'.$paiement->etudiant_id.'/'.Str::random(40).'.'.$extension;

        try {
            return DB::transaction(function () use ($paiement, $par, $empreinte, $octets, $chemin) {
                Paiement::whereKey($paiement->id)->lockForUpdate()->first();
                $existant = Recu::where('statut', '!=', 'rejete')->where('empreinte', $empreinte)->first(['id']);
                if ($existant) {
                    throw new DomainException("Ce fichier est déjà enregistré (reçu n° {$existant->id}) : il ne peut pas servir de preuve une seconde fois.");
                }

                Storage::disk(Recu::DISQUE)->put($chemin, $octets, 'private');

                $recu = Recu::create([
                    'paiement_id' => $paiement->id,
                    'etudiant_id' => $paiement->etudiant_id,
                    'reference' => $paiement->reference_banque,
                    'montant_declare' => $paiement->montant,
                    'devise_declaree' => $paiement->devise,
                    'date_recu' => $paiement->date_paiement,
                    'fichier' => $chemin,
                    'empreinte' => $empreinte,
                    'statut' => 'valide',
                    'valide_par' => $par->id,
                    'valide_le' => now(),
                ]);
                activity('finances')->performedOn($recu)->causedBy($par)->withProperties(['paiement_id' => $paiement->id])->log('Preuve de paiement jointe');

                return $recu;
            });
        } catch (\Throwable $e) {
            Storage::disk(Recu::DISQUE)->delete($chemin); // pas de fichier orphelin si l'enregistrement échoue
            throw $e;
        }
    }
}
