<?php

namespace App\Services;

use App\Models\AnneeAcademique;
use App\Models\CategoriePersonnel;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Models\Paiement;
use App\Models\Personnel;
use App\Models\Service;
use App\Models\StatutPersonnel;
use App\Support\Montant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chiffres du tableau de bord du Comité (M5). Uniquement des totaux : aucune fiche individuelle n'en sort.
 *
 * Tout est calculé à la demande (aucun cache) : les chiffres sont ceux de la base à l'instant de la requête.
 * Les montants du recouvrement viennent de SituationFinanciere (même calcul que la fiche d'un étudiant),
 * en centimes de la devise de référence (USD).
 *
 * Périmètre : les étudiants et le personnel archivés sont exclus de tous les chiffres.
 */
class TableauDeBord
{
    public function __construct(private SituationFinanciere $finance) {}

    /** Années académiques, de la plus récente à la plus ancienne. */
    public function annees(): Collection
    {
        return AnneeAcademique::orderByDesc('debut')->orderByDesc('id')->get();
    }

    /** Année en cours, sinon la plus récente, sinon null (base vide). */
    public function anneeParDefaut(): ?AnneeAcademique
    {
        return AnneeAcademique::where('en_cours', true)->first() ?? $this->annees()->first();
    }

    /** Tout ce que montre le tableau de bord (et ses exports) pour une année. */
    public function instantane(?AnneeAcademique $annee): array
    {
        return [
            'annee' => $annee,
            'genere_le' => now(),
            'devise' => Montant::deviseReference(),
            'etudiants' => $this->effectifsEtudiants($annee),
            'personnel' => $this->effectifsPersonnel(),
            'recouvrement' => $this->recouvrement($annee),
            'evolution' => $this->evolution(),
        ];
    }

    /**
     * Étudiants inscrits pour l'année (une inscription = un étudiant), faculté déduite de l'auditoire,
     * répartis par statut de l'inscription. Les étudiants archivés ne sont pas comptés.
     *
     * @return array{total: int, statuts: array<string, int>, facultes: list<array<string, mixed>>}
     */
    public function effectifsEtudiants(?AnneeAcademique $annee): array
    {
        $lignes = $annee ? DB::table('inscriptions')
            ->join('etudiants', 'etudiants.id', '=', 'inscriptions.etudiant_id')
            ->join('auditoires', 'auditoires.id', '=', 'inscriptions.auditoire_id')
            ->whereNull('etudiants.deleted_at')
            ->where('inscriptions.annee_academique_id', $annee->id)
            ->groupBy('auditoires.faculte_id', 'inscriptions.statut')
            ->selectRaw('auditoires.faculte_id as faculte_id, inscriptions.statut as statut, count(*) as n')
            ->get() : collect();

        $statuts = collect(Etudiant::STATUTS)->map(fn () => 0)->all();
        foreach ($lignes as $l) {
            $statuts[$l->statut] = ($statuts[$l->statut] ?? 0) + (int) $l->n;
        }

        $facultes = $this->facultesAvecDonnees($lignes->pluck('faculte_id'))->map(function (Faculte $f) use ($lignes) {
            $s = collect(Etudiant::STATUTS)->map(fn () => 0)->all();
            foreach ($lignes->where('faculte_id', $f->id) as $l) {
                $s[$l->statut] = ($s[$l->statut] ?? 0) + (int) $l->n;
            }

            return ['faculte_id' => $f->id, 'faculte' => $f->nom, 'sigle' => $f->sigle, 'total' => array_sum($s), 'statuts' => $s];
        })->values()->all();

        return ['total' => array_sum($statuts), 'statuts' => $statuts, 'facultes' => $facultes];
    }

    /**
     * Personnel en poste (fiches non archivées) : par groupe et par catégorie (réutilise Personnel::effectifsParGroupe
     * et effectifsParCategorie, donc toute catégorie ajoutée est comptée), puis par service, faculté et statut,
     * chaque ligne étant ventilée par groupe.
     *
     * @return array<string, mixed>
     */
    public function effectifsPersonnel(): array
    {
        $groupes = collect(CategoriePersonnel::GROUPES)
            ->union(CategoriePersonnel::query()->distinct()->pluck('groupe')->mapWithKeys(fn ($g) => [$g => $g]));
        $parGroupe = Personnel::effectifsParGroupe();

        return [
            'total' => (int) $parGroupe->sum(),
            'groupes' => $groupes->map(fn ($libelle, $cle) => ['cle' => $cle, 'libelle' => $libelle, 'effectif' => (int) ($parGroupe[$cle] ?? 0)])->values()->all(),
            'categories' => Personnel::effectifsParCategorie()->map(fn ($n, $libelle) => ['libelle' => $libelle, 'effectif' => (int) $n])->values()->all(),
            'par_service' => $this->personnelPar('service_id', Service::pluck('nom', 'id'), $groupes),
            'par_faculte' => $this->personnelPar('faculte_id', Faculte::pluck('nom', 'id'), $groupes),
            'par_statut' => $this->personnelPar('statut_personnel_id', StatutPersonnel::orderBy('ordre')->orderBy('libelle')->pluck('libelle', 'id'), $groupes),
        ];
    }

    /**
     * Personnel ventilé selon une colonne de rattachement et par groupe. Les fiches sans valeur vont dans « Non renseigné ».
     *
     * @param  Collection<int, string>  $libelles  id => libellé
     * @param  Collection<string, string>  $groupes
     * @return list<array<string, mixed>>
     */
    private function personnelPar(string $colonne, Collection $libelles, Collection $groupes): array
    {
        $lignes = DB::table('personnels')
            ->join('categories_personnel', 'categories_personnel.id', '=', 'personnels.categorie_personnel_id')
            ->whereNull('personnels.deleted_at')
            ->groupBy("personnels.$colonne", 'categories_personnel.groupe')
            ->selectRaw("personnels.$colonne as cle, categories_personnel.groupe as groupe, count(*) as n")
            ->get();

        $ordre = $libelles->keys()->all();
        $lignesParCle = $lignes->groupBy(fn ($l) => $l->cle ?? 'aucun');
        $sortie = [];
        foreach ($lignesParCle as $cle => $groupe) {
            $parGroupe = $groupes->map(fn ($l, $g) => (int) $groupe->where('groupe', $g)->sum('n'))->all();
            $sortie[] = [
                'libelle' => $cle === 'aucun' ? 'Non renseigné' : ($libelles[$cle] ?? "#$cle"),
                'groupes' => $parGroupe,
                'total' => (int) $groupe->sum('n'),
                'rang' => $cle === 'aucun' ? PHP_INT_MAX : (array_search($cle, $ordre) === false ? PHP_INT_MAX - 1 : array_search($cle, $ordre)),
            ];
        }
        usort($sortie, fn ($a, $b) => [$a['rang'], $a['libelle']] <=> [$b['rang'], $b['libelle']]);

        // Un service ou une faculté sans personnel apparaît aussi, avec zéro, pour les listes de rattachement.
        if ($colonne !== 'statut_personnel_id') {
            $presents = collect($sortie)->pluck('libelle');
            foreach ($libelles as $libelle) {
                if (! $presents->contains($libelle)) {
                    $sortie[] = ['libelle' => $libelle, 'groupes' => $groupes->map(fn () => 0)->all(), 'total' => 0, 'rang' => PHP_INT_MAX - 1];
                }
            }
        }

        return array_map(function ($l) {
            unset($l['rang']);

            return $l;
        }, $sortie);
    }

    /**
     * Recouvrement d'une année, par faculté, en centimes de la devise de référence.
     * « taux » = part de l'attendu couverte : (attendu − reste) / attendu, sans compter les excédents ; null si rien n'est attendu.
     *
     * @return array<string, mixed>
     */
    public function recouvrement(?AnneeAcademique $annee, bool $avecNonComptabilise = true): array
    {
        $vide = ['attendu' => 0, 'paye' => 0, 'reste' => 0, 'excedent' => 0, 'inscrits' => 0];
        $parFaculte = [];
        $sansTaux = 0;
        $fraisIncomplets = 0;
        if ($annee) {
            foreach ($this->finance->pourAnnee($annee) as $r) {
                $fid = $r['inscription']->auditoire->faculte_id;
                $parFaculte[$fid] ??= $vide;
                $parFaculte[$fid]['attendu'] += $r['attendu'];
                $parFaculte[$fid]['paye'] += $r['paye'];
                $parFaculte[$fid]['reste'] += $r['reste'];
                $parFaculte[$fid]['excedent'] += $r['excedent'];
                $parFaculte[$fid]['inscrits']++;
                $sansTaux += count($r['ecarts']);
                $fraisIncomplets += $r['incomplet'] ? 1 : 0;
            }
        }

        $facultes = $this->facultesAvecDonnees(collect(array_keys($parFaculte)))->map(function (Faculte $f) use ($parFaculte, $vide) {
            $v = $parFaculte[$f->id] ?? $vide;

            return ['faculte_id' => $f->id, 'faculte' => $f->nom, 'sigle' => $f->sigle] + $v + ['taux' => $this->taux($v['attendu'], $v['reste'])];
        })->values()->all();

        $total = $vide;
        foreach ($facultes as $f) {
            foreach ($vide as $k => $_) {
                $total[$k] += $f[$k];
            }
        }
        $total['taux'] = $this->taux($total['attendu'], $total['reste']);

        return [
            'facultes' => $facultes,
            'total' => $total,
            'non_comptabilise' => $avecNonComptabilise ? $this->nonComptabilise($annee, $sansTaux, $fraisIncomplets) : null,
        ];
    }

    /** @return float|null pourcentage (0 à 100, une décimale) ou null s'il n'y a rien d'attendu */
    private function taux(int $attendu, int $reste): ?float
    {
        return $attendu > 0 ? round(($attendu - $reste) / $attendu * 100, 1) : null;
    }

    /**
     * Ce que le recouvrement ne compte pas, pour que le Comité le sache : paiements en écart ou non rapprochés,
     * paiements rapprochés sans taux de change, inscriptions dont un frais n'a pas de taux, paiements d'étudiants archivés.
     *
     * @return array<string, int>
     */
    private function nonComptabilise(?AnneeAcademique $annee, int $sansTaux, int $fraisIncomplets): array
    {
        $r = ['ecarts' => 0, 'ecarts_montant' => 0, 'ecarts_sans_taux' => 0, 'non_rapproches' => 0, 'sans_taux' => $sansTaux, 'frais_sans_taux' => $fraisIncomplets, 'etudiants_archives' => 0];
        if (! $annee) {
            return $r;
        }
        $parAnnee = fn () => Paiement::where('annee_academique_id', $annee->id)->whereNull('annule_le');

        foreach ($parAnnee()->where('statut_rapprochement', 'ecart')->get() as $p) {
            $r['ecarts']++;
            $usd = $this->finance->enReference($p->montant, $p->devise, $p->date_paiement);
            $usd === null ? $r['ecarts_sans_taux']++ : $r['ecarts_montant'] += $usd;
        }
        $r['non_rapproches'] = $parAnnee()->where('statut_rapprochement', 'non_rapproche')->count();
        $r['etudiants_archives'] = $parAnnee()->where('statut_rapprochement', 'rapproche')
            ->whereIn('etudiant_id', Etudiant::onlyTrashed()->select('id'))->count();

        return $r;
    }

    /**
     * Une ligne par année académique (de la plus ancienne à la plus récente) : étudiants inscrits (archivés exclus),
     * attendu et perçu en centimes.
     *
     * @return list<array<string, mixed>>
     */
    public function evolution(): array
    {
        $effectifs = DB::table('inscriptions')
            ->join('etudiants', 'etudiants.id', '=', 'inscriptions.etudiant_id')
            ->whereNull('etudiants.deleted_at')
            ->groupBy('inscriptions.annee_academique_id')
            ->selectRaw('inscriptions.annee_academique_id as annee_id, count(*) as n')
            ->pluck('n', 'annee_id');

        return AnneeAcademique::orderBy('debut')->orderBy('id')->get()->map(function (AnneeAcademique $a) use ($effectifs) {
            $t = $this->recouvrement($a, false)['total'];

            return [
                'annee_id' => $a->id, 'annee' => $a->libelle, 'etudiants' => (int) ($effectifs[$a->id] ?? 0),
                'attendu' => $t['attendu'], 'paye' => $t['paye'], 'reste' => $t['reste'], 'taux' => $t['taux'],
            ];
        })->all();
    }

    /** Facultés actives, plus toute faculté (même désactivée) qui a des chiffres. */
    private function facultesAvecDonnees(Collection $idsAvecDonnees): Collection
    {
        $ids = $idsAvecDonnees->filter()->unique()->all();

        return Faculte::where('actif', true)->orWhereIn('id', $ids)->orderBy('nom')->get();
    }
}
