<?php

namespace Tests\Feature\Concerns;

use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Models\Frais;
use App\Models\FraisConnexe;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\TauxChange;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/** Jeu de données fictives du module M3 : une faculté, un auditoire, des frais de 1000 USD en 3 tranches. */
trait DonneesFinancieres
{
    protected Faculte $faculte;
    protected Auditoire $auditoire;
    protected AnneeAcademique $annee;
    protected Frais $frais;
    protected Etudiant $etudiant;
    protected Inscription $inscription;

    protected function preparerDonneesFinancieres(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->faculte = Faculte::create(['nom' => 'Faculté fictive', 'sigle' => 'FF']);
        $this->auditoire = Auditoire::create(['faculte_id' => $this->faculte->id, 'intitule' => 'Licence 1', 'niveau' => 'L1']);
        $this->annee = AnneeAcademique::create(['libelle' => '2026-2027', 'debut' => '2026-10-01', 'fin' => '2027-07-31', 'en_cours' => true]);
        $this->frais = $this->fraisPour($this->annee, $this->auditoire, [400, 300, 300]);
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0004, 'date_debut' => '2026-10-01']);
        $this->etudiant = $this->etudiant('T-001');
        $this->inscription = $this->inscrire($this->etudiant, $this->annee, $this->auditoire);
    }

    /** @param list<int|float> $tranches */
    protected function fraisPour(AnneeAcademique $annee, Auditoire $auditoire, array $tranches, string $devise = 'USD'): Frais
    {
        $f = Frais::create(['annee_academique_id' => $annee->id, 'auditoire_id' => $auditoire->id, 'libelle' => 'Frais académiques', 'montant_total' => array_sum($tranches), 'devise' => $devise]);
        foreach ($tranches as $i => $montant) {
            $f->tranches()->create(['numero' => $i + 1, 'montant' => $montant]);
        }

        return $f;
    }

    protected function etudiant(string $matricule): Etudiant
    {
        return Etudiant::create(['matricule' => $matricule, 'nom' => 'Nom'.$matricule, 'sexe' => 'F', 'statut' => 'inscrit']);
    }

    protected function inscrire(Etudiant $e, AnneeAcademique $annee, Auditoire $auditoire): Inscription
    {
        return Inscription::create(['etudiant_id' => $e->id, 'annee_academique_id' => $annee->id, 'auditoire_id' => $auditoire->id, 'statut' => 'inscrit']);
    }

    protected function connexe(string $libelle, float $montant, array $portee = [], ?AnneeAcademique $annee = null, string $devise = 'USD'): FraisConnexe
    {
        return FraisConnexe::create($portee + ['annee_academique_id' => ($annee ?? $this->annee)->id, 'libelle' => $libelle, 'montant' => $montant, 'devise' => $devise]);
    }

    /** Paiement déjà rapproché (contourne le contrôle) pour tester le seul calcul. */
    protected function paiementRapproche(float $montant, string $devise = 'USD', string $date = '2026-11-01', array $extra = []): Paiement
    {
        return Paiement::create($extra + [
            'etudiant_id' => $this->etudiant->id, 'annee_academique_id' => $this->annee->id, 'montant' => $montant, 'devise' => $devise,
            'date_paiement' => $date, 'source' => 'saisie', 'statut_rapprochement' => 'rapproche',
        ]);
    }

    protected function utilisateur(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }
}
