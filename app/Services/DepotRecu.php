<?php

namespace App\Services;

use App\Models\Devise;
use App\Models\Etudiant;
use App\Models\Recu;
use App\Models\Tranche;
use App\Models\User;
use App\Support\ImageRecu;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dépôt d'un reçu par l'étudiant connecté (F4.3).
 *
 * - Le reçu est toujours rattaché à l'étudiant passé en paramètre (déduit de la session), jamais à un identifiant du formulaire.
 * - Le type du fichier est lu dans son CONTENU (pas dans son nom ni dans le type annoncé par le navigateur) ; seuls
 *   JPEG, PNG, WebP et PDF sont acceptés. Le nom stocké est aléatoire, l'extension vient du type réel.
 * - Rien n'est rapproché ici : le reçu arrive « en attente » et le service de contrôle le traite (écran Reçus, M3).
 */
class DepotRecu
{
    /** Taille maximale du fichier déposé, en Ko (réglée aussi côté formulaire). */
    public const TAILLE_MAX_KO = 5120;

    /** Types acceptés (lus dans le contenu) → extension de stockage. */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private SituationFinanciere $situation) {}

    /**
     * Frais que l'étudiant peut désigner (ceux de sa dernière inscription) : « t:frais:numéro » ou « c:id » → libellé.
     *
     * @return array<string, string>
     */
    public function optionsFrais(Etudiant $etudiant): array
    {
        $inscription = $etudiant->derniereInscription;
        if (! $inscription) {
            return [];
        }
        $dues = $this->situation->echeances($inscription);
        $options = [];
        foreach ($dues['tranches'] as $t) {
            $options["t:{$t['frais_id']}:{$t['numero']}"] = "{$t['frais']} – tranche {$t['numero']}".($t['libelle'] ? " ({$t['libelle']})" : '');
        }
        foreach ($dues['connexes'] as $c) {
            $options["c:{$c['id']}"] = $c['libelle'];
        }

        return $options;
    }

    /** @param array{reference: string, montant: string|float, devise: string, date_recu: string, frais?: ?string} $donnees */
    public function deposer(Etudiant $etudiant, User $par, array $donnees, UploadedFile $fichier): Recu
    {
        $contenu = @file_get_contents($fichier->getRealPath());
        if ($contenu === false || $contenu === '') {
            throw new DomainException('Le fichier est vide ou illisible.');
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenu);
        if (! isset(self::TYPES[$type])) {
            throw new DomainException('Type de fichier non accepté : déposez une photo (JPEG, PNG, WebP) ou un PDF.');
        }
        if (! Devise::where('code', $donnees['devise'])->where('actif', true)->exists()) {
            throw new DomainException('Devise inconnue.');
        }

        $empreinte = hash('sha256', $contenu);
        $reference = trim(preg_replace('/\s+/u', ' ', $donnees['reference']));
        [$trancheId, $connexeId] = $this->resoudreFrais($etudiant, $donnees['frais'] ?? null);

        // Image : réduite et ré-encodée ; PDF (ou image trop grande pour être décodée ici) : conservé tel quel.
        $octets = $contenu;
        $extension = self::TYPES[$type];
        if (str_starts_with($type, 'image/')) {
            $reduit = ImageRecu::reduire($contenu);
            if ($reduit !== null) {
                [$octets, $extension] = [$reduit, 'jpg'];
            }
        }

        $chemin = Recu::DOSSIER.'/'.$etudiant->id.'/'.Str::random(40).'.'.$extension;

        try {
            return DB::transaction(function () use ($etudiant, $par, $donnees, $reference, $empreinte, $trancheId, $connexeId, $octets, $chemin) {
                // Verrou sur la fiche : deux envois simultanés (double clic) passent l'un après l'autre.
                Etudiant::whereKey($etudiant->id)->lockForUpdate()->first();
                $this->refuserLesDoublons($etudiant, $reference, $empreinte);

                Storage::disk(Recu::DISQUE)->put($chemin, $octets, 'private');

                $recu = Recu::create([
                    'etudiant_id' => $etudiant->id,
                    'reference' => $reference,
                    'montant_declare' => $donnees['montant'],
                    'devise_declaree' => $donnees['devise'],
                    'date_recu' => $donnees['date_recu'],
                    'tranche_id' => $trancheId,
                    'frais_connexe_id' => $connexeId,
                    'fichier' => $chemin,
                    'empreinte' => $empreinte,
                    'statut' => 'en_attente',
                ]);
                activity('espace_etudiant')->performedOn($recu)->causedBy($par)->log('Dépôt de reçu');

                return $recu;
            });
        } catch (\Throwable $e) {
            Storage::disk(Recu::DISQUE)->delete($chemin); // pas de fichier orphelin si l'enregistrement échoue
            throw $e;
        }
    }

    /** Un reçu rejeté peut être redéposé (corrigé) ; en attente ou validé, il ne peut pas l'être une seconde fois. */
    private function refuserLesDoublons(Etudiant $etudiant, string $reference, string $empreinte): void
    {
        $existants = Recu::where('statut', '!=', 'rejete')
            ->where(fn ($q) => $q->where('empreinte', $empreinte)->orWhereRaw('UPPER(reference) = ?', [mb_strtoupper($reference)]))
            ->get(['id', 'etudiant_id']);

        if ($existants->contains('etudiant_id', $etudiant->id)) {
            throw new DomainException('Vous avez déjà déposé ce reçu (même fichier ou même référence). Consultez la liste de vos reçus.');
        }
        if ($existants->isNotEmpty()) {
            // Même message pour toute référence déjà connue, sans rien dire de son propriétaire.
            throw new DomainException("Cette référence de reçu est déjà enregistrée. Si vous pensez qu'il s'agit d'une erreur, contactez le service de contrôle des reçus.");
        }
    }

    /** @return array{0: ?int, 1: ?int} [tranche_id, frais_connexe_id], après contrôle que le choix est bien l'un de ses frais */
    private function resoudreFrais(Etudiant $etudiant, ?string $choix): array
    {
        if (blank($choix)) {
            return [null, null];
        }
        if (! array_key_exists($choix, $this->optionsFrais($etudiant))) {
            throw new DomainException('Ce frais ne fait pas partie de vos frais.');
        }
        if (str_starts_with($choix, 'c:')) {
            return [null, (int) substr($choix, 2)];
        }
        [, $fraisId, $numero] = explode(':', $choix);

        return [Tranche::where('frais_id', (int) $fraisId)->where('numero', (int) $numero)->value('id'), null];
    }
}
