<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\Recu;
use App\Models\User;
use App\Support\Montant;
use Carbon\CarbonInterface;
use DomainException;

/**
 * Rapprochement des paiements (F3.3) et détection des écarts (F3.5).
 *
 * Un paiement est rattaché à l'étudiant par son matricule, ou à défaut par la référence d'un reçu.
 * Écarts, dans cet ordre de contrôle :
 *  - sans_etudiant     : ni matricule ni référence de reçu ne correspond à un étudiant ;
 *  - sans_inscription  : étudiant trouvé, mais aucune inscription pour déterminer l'année et les frais ;
 *  - taux_manquant     : devise non-référence sans taux de change à la date du paiement.
 * Décision de Chadrack : le montant n'est jamais une cause d'écart. Un paiement identifié à un étudiant (matricule ou
 * référence de reçu), avec une inscription et convertible, est « rapproché » et COMPTE dans le total quel que soit
 * son montant (paiement partiel d'une tranche accepté ; un excédent est seulement signalé, jamais exclu).
 * Un écart reste exclu du total jusqu'à ce qu'un utilisateur autorisé le rapproche à la main.
 */
class Rapprochement
{
    public function __construct(private SituationFinanciere $situation) {}

    /** Évalue (ou réévalue) un paiement : identifie l'étudiant, l'année, puis contrôle taux et montant. */
    public function traiter(Paiement $p): Paiement
    {
        if ($p->estAnnule()) {
            return $p;
        }

        $etudiant = $p->etudiant_id ? Etudiant::withTrashed()->find($p->etudiant_id) : $this->identifier($p);
        if (! $etudiant) {
            return $this->ecart($p, 'sans_etudiant', 'Aucun étudiant ne correspond à « '.($p->reference_origine ?: 'aucune référence').' » (matricule ou référence de reçu).', null, null);
        }

        $inscription = $this->inscriptionPour($etudiant, $p);
        if (! $inscription) {
            return $this->ecart($p, 'sans_inscription', "Étudiant {$etudiant->matricule} sans inscription pour cette date : année et frais indéterminés.", $etudiant, null);
        }

        $usd = $this->situation->enReference($p->montant, $p->devise, $p->date_paiement);
        if ($usd === null) {
            return $this->ecart($p, 'taux_manquant', "Pas de taux de change {$p->devise}→".Montant::deviseReference().' au '.$p->date_paiement->format('d/m/Y').' : saisir le taux (Finances → Taux de change) puis réévaluer.', $etudiant, $inscription);
        }

        $p->fill([
            'etudiant_id' => $etudiant->id,
            'annee_academique_id' => $inscription->annee_academique_id,
            'statut_rapprochement' => 'rapproche',
            'type_ecart' => null,
            'motif_ecart' => null,
        ])->save();
        $this->lierRecu($p);

        return $p;
    }

    /**
     * Rapprochement manuel par un utilisateur autorisé. Impossible sans taux de change (le calcul
     * exclurait le paiement).
     */
    public function rapprocherManuellement(Paiement $p, Etudiant $etudiant, User $par): Paiement
    {
        if ($p->estAnnule()) {
            throw new DomainException('Ce paiement est annulé.');
        }
        if ($this->situation->enReference($p->montant, $p->devise, $p->date_paiement) === null) {
            throw new DomainException("Pas de taux de change {$p->devise}→".Montant::deviseReference().' à la date du paiement : saisissez-le d\'abord.');
        }
        $p->etudiant_id = $etudiant->id;
        $inscription = $this->inscriptionPour($etudiant, $p);
        if (! $inscription) {
            throw new DomainException("L'étudiant {$etudiant->matricule} n'a aucune inscription : impossible de rattacher le paiement à une année.");
        }

        $p->fill([
            'annee_academique_id' => $inscription->annee_academique_id,
            'statut_rapprochement' => 'rapproche',
            'type_ecart' => null,
            'motif_ecart' => null,
            'rapproche_par' => $par->id,
            'rapproche_le' => now(),
        ])->save();
        $this->lierRecu($p);

        return $p;
    }

    /** Annulation (jamais de suppression) : le paiement sort du calcul, avec son motif. */
    public function annuler(Paiement $p, string $motif): Paiement
    {
        if (blank(trim($motif))) {
            throw new DomainException("Le motif d'annulation est obligatoire.");
        }
        $p->fill(['annule_le' => now(), 'motif_annulation' => trim($motif)])->save();

        return $p;
    }

    /** Réévalue tous les paiements en écart (ex. après saisie d'un taux de change ou d'un nouvel étudiant). */
    public function reevaluerEcarts(): int
    {
        $corriges = 0;
        Paiement::enEcart()->orderBy('id')->each(function (Paiement $p) use (&$corriges) {
            if ($this->traiter($p)->statut_rapprochement === 'rapproche') {
                $corriges++;
            }
        });

        return $corriges;
    }

    private function identifier(Paiement $p): ?Etudiant
    {
        $ref = trim((string) $p->reference_origine);
        if ($ref === '') {
            return null;
        }
        $etudiant = Etudiant::withTrashed()->where('matricule', $ref)->first();
        if ($etudiant) {
            return $etudiant;
        }
        $recu = Recu::where('reference', $ref)->first();

        return $recu ? Etudiant::withTrashed()->find($recu->etudiant_id) : null;
    }

    /** Inscription visée : celle de l'année du paiement s'il en a une, sinon l'année qui contient sa date. */
    private function inscriptionPour(Etudiant $etudiant, Paiement $p): ?Inscription
    {
        $inscriptions = $etudiant->inscriptions()->with('anneeAcademique')->get();
        if ($p->annee_academique_id) {
            return $inscriptions->firstWhere('annee_academique_id', $p->annee_academique_id);
        }

        return $this->inscriptionPourDate($inscriptions, $p->date_paiement);
    }

    /** L'année qui contient la date ; sinon la dernière commencée avant ; sinon la première à venir. */
    private function inscriptionPourDate($inscriptions, CarbonInterface $date): ?Inscription
    {
        $dedans = $inscriptions->first(fn ($i) => $i->anneeAcademique->debut->lte($date) && $i->anneeAcademique->fin->gte($date));
        if ($dedans) {
            return $dedans;
        }
        $avant = $inscriptions->filter(fn ($i) => $i->anneeAcademique->debut->lte($date))->sortByDesc(fn ($i) => $i->anneeAcademique->debut)->first();

        return $avant ?? $inscriptions->sortBy(fn ($i) => $i->anneeAcademique->debut)->first();
    }

    private function ecart(Paiement $p, string $type, string $motif, ?Etudiant $etudiant, ?Inscription $inscription): Paiement
    {
        $p->fill([
            'etudiant_id' => $etudiant?->id,
            'annee_academique_id' => $inscription?->annee_academique_id ?? $p->annee_academique_id,
            'statut_rapprochement' => 'ecart',
            'type_ecart' => $type,
            'motif_ecart' => $motif,
        ])->save();

        return $p;
    }

    /** Si le paiement a été retrouvé par la référence d'un reçu, le reçu y est rattaché. */
    private function lierRecu(Paiement $p): void
    {
        $ref = trim((string) $p->reference_origine);
        if ($ref === '' || ! $p->etudiant_id) {
            return;
        }
        Recu::where('reference', $ref)->where('etudiant_id', $p->etudiant_id)->whereNull('paiement_id')
            ->get()->each(fn (Recu $r) => $r->update(['paiement_id' => $p->id])); // un par un : chaque rattachement est journalisé
    }
}
