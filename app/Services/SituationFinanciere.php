<?php

namespace App\Services;

use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use App\Models\Frais;
use App\Models\FraisConnexe;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\TauxChange;
use App\Support\Montant;
use Illuminate\Support\Collection;

/**
 * Calcul du reste à payer (F3.1 et F3.4), réutilisable par l'espace étudiant (M4) et le tableau de bord (M5).
 *
 * Pour une inscription (étudiant, année, auditoire) :
 *   attendu = frais de l'année pour l'auditoire (tranches) + frais connexes applicables (payés une seule fois)
 *   payé    = paiements rapprochés et non annulés de cette année, convertis en USD
 *   reste   = attendu - payé (jamais négatif ; le surplus est donné à part dans « excedent »)
 * Tout est en centimes de la devise de référence (USD). Aucun taux inventé : sans taux pour la date,
 * le paiement est exclu et signalé. Les paiements en CDF sont convertis au taux de leur date de paiement ;
 * les frais en devise non-référence sont convertis « selon le taux du jour » (décision de Chadrack) : le taux en
 * vigueur le jour du calcul. Conséquence assumée : l'attendu d'une année, même clôturée, peut bouger avec le taux du jour.
 *
 * Imputation (règle proposée, à confirmer) : les paiements désignant un frais connexe s'imputent d'abord
 * sur ce frais ; tout le reste s'impute dans l'ordre des tranches (frais par id, puis numéro de tranche),
 * puis sur les frais connexes encore dus.
 */
class SituationFinanciere
{
    /** Mémos actifs uniquement pendant un calcul en lot (pourAnnee) : jamais de cache entre deux appels. */
    private ?array $memoTaux = null;

    private ?array $memoEcheances = null;

    /** @return array<string, mixed> */
    public function pourInscription(Inscription $inscription): array
    {
        $paiements = Paiement::comptabilises()
            ->where('etudiant_id', $inscription->etudiant_id)
            ->where('annee_academique_id', $inscription->annee_academique_id)
            ->orderBy('date_paiement')->orderBy('id')->get();

        return $this->calculer($inscription, $paiements);
    }

    /**
     * Situation de toutes les inscriptions d'une année (étudiants archivés exclus), en lot : mêmes règles que
     * pourInscription (c'est le même calcul), mais les frais sont lus une fois par auditoire, les paiements en une
     * requête et les taux une fois par (devise, date).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pourAnnee(AnneeAcademique $annee): Collection
    {
        $this->memoTaux = [];
        $this->memoEcheances = [];
        try {
            $inscriptions = Inscription::where('annee_academique_id', $annee->id)
                ->whereHas('etudiant')
                ->with(['anneeAcademique', 'auditoire'])->orderBy('id')->get();
            $paiements = Paiement::comptabilises()->where('annee_academique_id', $annee->id)
                ->orderBy('date_paiement')->orderBy('id')->get()->groupBy('etudiant_id');

            return $inscriptions->map(fn (Inscription $i) => $this->calculer($i, $paiements->get($i->etudiant_id, collect())));
        } finally {
            $this->memoTaux = null;
            $this->memoEcheances = null;
        }
    }

    /**
     * @param  iterable<Paiement>  $paiements  paiements comptabilisés de l'étudiant pour l'année, par date puis id
     * @return array<string, mixed>
     */
    private function calculer(Inscription $inscription, iterable $paiements): array
    {
        $reference = Montant::deviseReference();
        $dues = $this->echeances($inscription);

        // 1. Paiements pris en compte, convertis.
        $ecarts = [];
        $parConnexe = [];
        $pool = 0;
        $paye = 0;
        foreach ($paiements as $p) {
            $usd = $this->enReference($p->montant, $p->devise, $p->date_paiement, $reference);
            if ($usd === null) {
                $ecarts[] = ['paiement' => $p, 'motif' => "Taux de change {$p->devise}→{$reference} manquant au ".$p->date_paiement->format('d/m/Y').' : paiement exclu du total.'];

                continue;
            }
            $paye += $usd;
            if ($p->frais_connexe_id) {
                $parConnexe[$p->frais_connexe_id] = ($parConnexe[$p->frais_connexe_id] ?? 0) + $usd;
            } else {
                $pool += $usd;
            }
        }

        // 2. Frais connexes désignés, puis imputation du reste sur les tranches dans l'ordre.
        $connexes = [];
        foreach ($dues['connexes'] as $c) {
            $direct = min($parConnexe[$c['id']] ?? 0, $c['montant']);
            $pool += ($parConnexe[$c['id']] ?? 0) - $direct; // trop-perçu sur un connexe : retourne dans le pool
            $connexes[] = $c + ['paye' => $direct];
        }
        // Paiements « connexe » dont le frais n'est plus applicable : retombent dans le pool.
        foreach ($parConnexe as $id => $montant) {
            if (! collect($dues['connexes'])->contains('id', $id)) {
                $pool += $montant;
            }
        }

        $tranches = [];
        foreach ($dues['tranches'] as $t) {
            $part = min($pool, $t['montant']);
            $pool -= $part;
            $tranches[] = $t + ['paye' => $part, 'statut' => $this->statutDe($part, $t['montant'])];
        }
        foreach ($connexes as $i => $c) {
            $part = min($pool, $c['montant'] - $c['paye']);
            $pool -= $part;
            $connexes[$i]['paye'] += $part;
        }
        foreach ($connexes as $i => $c) {
            $connexes[$i]['statut'] = $this->statutDe($c['paye'], $c['montant']);
        }

        $attendu = collect($tranches)->sum('montant') + collect($connexes)->sum('montant');

        return [
            'inscription' => $inscription,
            'devise' => $reference,
            'attendu' => $attendu,
            'paye' => $paye,
            'reste' => max(0, $attendu - $paye),
            'excedent' => max(0, $paye - $attendu),
            'tranches' => $tranches,
            'connexes' => $connexes,
            'tranches_total' => count($tranches),
            'tranches_payees' => collect($tranches)->where('statut', 'paye')->count(),
            'ecarts' => $ecarts,
            'incomplet' => $dues['incomplet'],
            'alertes' => $dues['alertes'],
        ];
    }

    /** Une entrée par inscription de l'étudiant, de la plus récente à la plus ancienne. */
    public function pourEtudiant(Etudiant $etudiant): Collection
    {
        return $etudiant->inscriptions()->with(['anneeAcademique', 'auditoire.faculte'])->get()
            ->map(fn (Inscription $i) => $this->pourInscription($i));
    }

    /**
     * Ce que doit l'étudiant pour cette inscription, en centimes de la devise de référence.
     *
     * @return array{tranches: list<array<string, mixed>>, connexes: list<array<string, mixed>>, alertes: list<string>, incomplet: bool}
     */
    public function echeances(Inscription $inscription): array
    {
        if ($this->memoEcheances === null) {
            return $this->calculerEcheances($inscription);
        }
        $cle = $inscription->annee_academique_id.'|'.$inscription->auditoire_id;

        return $this->memoEcheances[$cle] ??= $this->calculerEcheances($inscription);
    }

    private function calculerEcheances(Inscription $inscription): array
    {
        $inscription->loadMissing(['anneeAcademique', 'auditoire']);
        $annee = $inscription->anneeAcademique;
        $auditoire = $inscription->auditoire;
        $reference = Montant::deviseReference();
        $alertes = [];
        $tranches = [];
        $connexes = [];

        // Décision de Chadrack : les frais en CDF sont convertis « selon le taux du jour » (jour du calcul).
        $jour = now()->toDateString();
        $taux = function (string $devise) use ($jour, $reference): ?string {
            return $devise === $reference ? '1' : TauxChange::pour($devise, $reference, $jour);
        };

        $frais = Frais::with('tranches')->where('annee_academique_id', $annee->id)
            ->where('auditoire_id', $auditoire->id)->orderBy('id')->get();

        foreach ($frais as $f) {
            $t = $taux($f->devise);
            if ($t === null) {
                $alertes[] = "Taux de change {$f->devise}→{$reference} manquant au ".now()->format('d/m/Y')." : « {$f->libelle} » non comptabilisé.";

                continue;
            }
            $lignes = $f->tranches->isEmpty()
                ? [['numero' => 1, 'libelle' => null, 'montant' => $f->montant_total, 'date_limite' => null]]
                : $f->tranches->map(fn ($tr) => ['numero' => $tr->numero, 'libelle' => $tr->libelle, 'montant' => $tr->montant, 'date_limite' => $tr->date_limite])->all();
            foreach ($lignes as $l) {
                $tranches[] = [
                    'frais_id' => $f->id, 'frais' => $f->libelle, 'numero' => $l['numero'], 'libelle' => $l['libelle'],
                    'date_limite' => $l['date_limite'],
                    'montant' => Montant::convertir(Montant::enCentimes($l['montant']), $t),
                ];
            }
        }

        $connexesApplicables = FraisConnexe::where('annee_academique_id', $annee->id)
            ->where(fn ($q) => $q->whereNull('faculte_id')->orWhere('faculte_id', $auditoire->faculte_id))
            ->where(fn ($q) => $q->whereNull('auditoire_id')->orWhere('auditoire_id', $auditoire->id))
            ->orderBy('id')->get();

        foreach ($connexesApplicables as $c) {
            $t = $taux($c->devise);
            if ($t === null) {
                $alertes[] = "Taux de change {$c->devise}→{$reference} manquant au ".now()->format('d/m/Y')." : « {$c->libelle} » non comptabilisé.";

                continue;
            }
            $connexes[] = ['id' => $c->id, 'libelle' => $c->libelle, 'montant' => Montant::convertir(Montant::enCentimes($c->montant), $t)];
        }

        usort($tranches, fn ($a, $b) => [$a['frais_id'], $a['numero']] <=> [$b['frais_id'], $b['numero']]);

        return ['tranches' => $tranches, 'connexes' => $connexes, 'alertes' => $alertes, 'incomplet' => $alertes !== []];
    }

    /** Montant converti en centimes de la devise de référence, ou null s'il n'y a pas de taux à cette date. */
    public function enReference(string|float $montant, string $devise, \Carbon\CarbonInterface|string $date, ?string $reference = null): ?int
    {
        $reference ??= Montant::deviseReference();
        $centimes = Montant::enCentimes($montant);
        if ($devise === $reference) {
            return $centimes;
        }
        $jour = $date instanceof \Carbon\CarbonInterface ? $date->toDateString() : (string) $date;
        if ($this->memoTaux === null) {
            $taux = TauxChange::pour($devise, $reference, $date);
        } else {
            $cle = $devise.'|'.$reference.'|'.$jour;
            if (! array_key_exists($cle, $this->memoTaux)) {
                $this->memoTaux[$cle] = TauxChange::pour($devise, $reference, $date);
            }
            $taux = $this->memoTaux[$cle];
        }

        return $taux === null ? null : Montant::convertir($centimes, $taux);
    }

    private function statutDe(int $paye, int $du): string
    {
        return $paye >= $du ? 'paye' : ($paye > 0 ? 'partiel' : 'impaye');
    }
}
