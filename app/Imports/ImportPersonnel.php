<?php

namespace App\Imports;

use App\Models\CategoriePersonnel;
use App\Models\Faculte;
use App\Models\Personnel;
use App\Models\Service;
use App\Models\StatutPersonnel;
use App\Support\LectureCellules;
use App\Support\MatriculePersonnel;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithLimit;
use Throwable;

/**
 * Import en masse du personnel (liste existante). Une ligne = une fiche. Les doublons sont ignorés
 * (jamais écrasés) et signalés ; les lignes en erreur sont listées avec leur numéro, sans bloquer les autres.
 *
 * Colonnes (première ligne, dans n'importe quel ordre, casse et accents indifférents) : matricule
 * (facultatif si un format est défini), nom, postnom, prenom, sexe (M ou F), date_naissance, telephone,
 * email, categorie, grade, fonction, statut, date_entree, service, faculte.
 *
 * Catégorie, service, faculté et statut viennent de la base (libellé, nom, sigle ou préfixe tel que saisi
 * dans l'application) ; l'import n'en crée jamais. Les valeurs du fichier sont du texte brut : aucune formule
 * n'est évaluée.
 */
class ImportPersonnel implements ToCollection, WithHeadingRow, WithLimit
{
    /** Nombre maximal de lignes de données par fichier (protège la mémoire du serveur). */
    public const MAX_LIGNES = 2000;

    public const COLONNES_OBLIGATOIRES = ['nom', 'sexe', 'categorie'];

    /** Autres intitulés d'en-têtes acceptés → nom de colonne officiel. */
    private const ALIAS = [
        'date_de_naissance' => 'date_naissance', 'naissance' => 'date_naissance',
        'date_d_entree' => 'date_entree', 'date_de_entree' => 'date_entree', 'entree' => 'date_entree',
        'e_mail' => 'email', 'mail' => 'email', 'courriel' => 'email',
        'post_nom' => 'postnom', 'pre_nom' => 'prenom',
        'tel' => 'telephone', 'phone' => 'telephone',
        'matricule_personnel' => 'matricule',
        'categorie_de_personnel' => 'categorie', 'categorie_personnel' => 'categorie',
    ];

    public int $crees = 0;

    /** @var array<int, string> lignes ignorées : numéro de ligne => motif */
    public array $doublons = [];

    /** @var array<int, string> lignes refusées : numéro de ligne => motif (ligne 1 = problème d'en-têtes ou de taille) */
    public array $erreurs = [];

    /** @var array<string, Collection> listes de référence, chargées une fois par import */
    private array $reference = [];

    public function __construct(private int $maxLignes = self::MAX_LIGNES) {}

    /** On lit une ligne de plus que le maximum, pour pouvoir refuser un fichier trop long sans le charger en entier. */
    public function limit(): int
    {
        return $this->maxLignes + 1;
    }

    public function collection(Collection $rows): void
    {
        $this->traiter($rows->map(fn ($r) => $r->toArray())->all());
    }

    /** @param array<int, array<string, mixed>> $lignes (ligne 1 = en-têtes, donc les données commencent à 2) */
    public function traiter(array $lignes): self
    {
        if (count($lignes) > $this->maxLignes) {
            $this->erreurs[1] = "Fichier trop long : {$this->maxLignes} lignes au plus par import. Aucune ligne importée, découpez le fichier.";

            return $this;
        }

        $lignes = array_map(fn ($l) => $this->normaliserEntetes($l), $lignes);

        $presentes = collect($lignes)->flatMap(fn ($l) => array_keys($l))->unique();
        $absentes = array_values(array_diff(self::COLONNES_OBLIGATOIRES, $presentes->all()));
        if ($lignes && $absentes) {
            $this->erreurs[1] = 'Colonne(s) obligatoire(s) absente(s) de la première ligne : '.implode(', ', $absentes).'.';

            return $this;
        }

        $vus = [];
        foreach ($lignes as $index => $ligne) {
            $numero = $index + 2;
            $d = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $ligne);

            if (collect($d)->filter(fn ($v) => filled($v))->isEmpty()) {
                continue; // ligne vide
            }

            try {
                $this->ligne($numero, $d, $vus);
            } catch (Throwable $e) {
                $this->erreurs[$numero] = $e instanceof DomainException ? $e->getMessage() : 'Erreur inattendue : '.$e->getMessage();
            }
        }

        return $this;
    }

    /** En-têtes tolérants : casse, accents, espaces et tirets indifférents, quelques variantes courantes. */
    private function normaliserEntetes(array $ligne): array
    {
        $resultat = [];
        foreach ($ligne as $cle => $valeur) {
            $cle = trim(Str::slug((string) $cle, '_'), '_');
            $resultat[self::ALIAS[$cle] ?? $cle] ??= $valeur;
        }

        return $resultat;
    }

    private function ligne(int $numero, array $d, array &$vus): void
    {
        if (blank($d['nom'] ?? null)) {
            throw new DomainException('Nom manquant.');
        }

        $sexe = strtoupper((string) ($d['sexe'] ?? ''));
        $sexe = ['MASCULIN' => 'M', 'FEMININ' => 'F', 'FÉMININ' => 'F'][$sexe] ?? $sexe;
        if (! in_array($sexe, ['M', 'F'], true)) {
            throw new DomainException('Sexe invalide (M ou F attendu).');
        }

        $naissance = filled($d['date_naissance'] ?? null) ? LectureCellules::date($d['date_naissance'], 'Date de naissance') : null;
        $entree = filled($d['date_entree'] ?? null) ? LectureCellules::date($d['date_entree'], "Date d'entrée") : null;

        if (filled($d['email'] ?? null) && ! filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            throw new DomainException("E-mail « {$d['email']} » invalide.");
        }

        $categorie = $this->trouver('categories', $d['categorie'] ?? null, 'Catégorie', true);
        $statut = $this->trouver('statuts', $d['statut'] ?? null, 'Statut');
        $service = $this->trouver('services', $d['service'] ?? null, 'Service');
        $faculte = $this->trouver('facultes', $d['faculte'] ?? null, 'Faculté');

        // Même règle que la saisie manuelle : au moins un service ou une faculté.
        if (! Personnel::aUnRattachement($service?->id, $faculte?->id)) {
            throw new DomainException(Personnel::MESSAGE_RATTACHEMENT);
        }

        // Doublons : même matricule, ou même identité (nom, postnom, prénom, date de naissance).
        $matricule = $d['matricule'] ?? null;
        if (filled($matricule)) {
            $matricule = (string) $matricule;
            if (Personnel::withTrashed()->where('matricule', $matricule)->exists()) {
                $this->doublons[$numero] = "Matricule {$matricule} déjà existant.";

                return;
            }
            if (isset($vus['m:'.$matricule])) {
                $this->doublons[$numero] = "Matricule {$matricule} en double dans le fichier.";

                return;
            }
        }
        $cle = null;
        if ($naissance) {
            $cle = $this->identite($d['nom'], $d['postnom'] ?? null, $d['prenom'] ?? null, $naissance->toDateString());
            $existe = Personnel::withTrashed()->whereDate('date_naissance', $naissance)->get(['nom', 'postnom', 'prenom'])
                ->contains(fn ($p) => $this->identite($p->nom, $p->postnom, $p->prenom, $naissance->toDateString()) === $cle);
            if ($existe || isset($vus[$cle])) {
                $this->doublons[$numero] = 'Même identité (nom, postnom, prénom, date de naissance) déjà présente.';

                return;
            }
        }

        $matriculeFinal = DB::transaction(function () use ($d, $sexe, $naissance, $entree, $matricule, $categorie, $statut, $service, $faculte) {
            $matricule = filled($matricule)
                ? $matricule
                : MatriculePersonnel::generer($categorie, $entree?->year);

            if (blank($matricule)) {
                throw new DomainException('Matricule manquant et aucun format de matricule du personnel défini dans les réglages.');
            }

            Personnel::create([
                'matricule' => $matricule,
                'nom' => $d['nom'],
                'postnom' => $d['postnom'] ?? null,
                'prenom' => $d['prenom'] ?? null,
                'sexe' => $sexe,
                'date_naissance' => $naissance,
                'telephone' => $d['telephone'] ?? null,
                'email' => $d['email'] ?? null,
                'categorie_personnel_id' => $categorie->id,
                'grade' => $d['grade'] ?? null,
                'fonction' => $d['fonction'] ?? null,
                'statut_personnel_id' => $statut?->id,
                'date_entree' => $entree,
                'service_id' => $service?->id,
                'faculte_id' => $faculte?->id,
            ]);

            return $matricule;
        });

        if ($cle) {
            $vus[$cle] = true;
        }
        $vus['m:'.$matriculeFinal] = true;
        $this->crees++;
    }

    private function identite(?string $nom, ?string $postnom, ?string $prenom, string $naissance): string
    {
        return Str::lower(Str::ascii(trim($nom).'|'.trim((string) $postnom).'|'.trim((string) $prenom).'|'.$naissance));
    }

    /**
     * Retrouve une valeur de paramétrage par son libellé, nom, sigle ou préfixe (casse et accents indifférents).
     * Ne crée jamais rien : une valeur inconnue, inactive ou ambiguë est une erreur de ligne.
     */
    private function trouver(string $liste, mixed $valeur, string $nom, bool $obligatoire = false): ?object
    {
        if (blank($valeur)) {
            if ($obligatoire) {
                throw new DomainException("{$nom} manquante.");
            }

            return null;
        }

        $norm = fn ($v) => Str::lower(Str::ascii(trim((string) $v)));
        $cherche = $norm($valeur);
        $champs = [
            'categories' => ['libelle', 'prefixe_matricule'],
            'statuts' => ['libelle'],
            'services' => ['nom', 'sigle'],
            'facultes' => ['nom', 'sigle'],
        ][$liste];

        $this->reference[$liste] ??= match ($liste) {
            'categories' => CategoriePersonnel::all(),
            'statuts' => StatutPersonnel::all(),
            'services' => Service::all(),
            'facultes' => Faculte::all(),
        };

        $trouves = $this->reference[$liste]->filter(
            fn ($m) => collect($champs)->contains(fn ($c) => filled($m->{$c}) && $norm($m->{$c}) === $cherche)
        );

        if ($trouves->isEmpty()) {
            throw new DomainException("{$nom} « {$valeur} » introuvable dans le paramétrage.");
        }
        if ($trouves->count() > 1) {
            throw new DomainException("{$nom} « {$valeur} » ambigu : plusieurs correspondances dans le paramétrage.");
        }
        $trouve = $trouves->first();
        if (! $trouve->actif) {
            throw new DomainException("{$nom} « {$valeur} » est désactivé(e) dans le paramétrage.");
        }

        return $trouve;
    }
}
