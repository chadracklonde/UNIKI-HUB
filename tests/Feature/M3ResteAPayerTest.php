<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Faculte;
use App\Models\Paiement;
use App\Models\TauxChange;
use App\Services\SituationFinanciere;
use App\Support\Montant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Calcul du reste à payer (F3.1, F3.4). Données fictives uniquement. */
class M3ResteAPayerTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
    }

    private function situation(): array
    {
        return app(SituationFinanciere::class)->pourInscription($this->inscription->fresh());
    }

    // ---- Paiements partiels (décision de Chadrack) ----

    public function test_une_tranche_peut_etre_partiellement_payee_avec_paye_et_du_par_tranche(): void
    {
        $this->paiementRapproche(150); // tranche 1 : 400 dus

        $s = $this->situation();

        $this->assertSame([15000, 0, 0], array_column($s['tranches'], 'paye'));
        $this->assertSame([40000, 30000, 30000], array_column($s['tranches'], 'montant'));
        $this->assertSame(['partiel', 'impaye', 'impaye'], array_column($s['tranches'], 'statut'));
        $this->assertSame(0, $s['tranches_payees']);
        $this->assertSame(85000, $s['reste']);
    }

    public function test_plusieurs_paiements_s_imputent_sur_plusieurs_tranches_dans_l_ordre(): void
    {
        $this->paiementRapproche(150, 'USD', '2026-11-01');
        $this->paiementRapproche(300, 'USD', '2026-11-02'); // 450 au total : tranche 1 payée, 50 sur la tranche 2
        $this->paiementRapproche(323.45, 'USD', '2026-11-03'); // 773,45 : tranche 2 payée (300), 73,45 sur la tranche 3

        $s = $this->situation();

        $this->assertSame([40000, 30000, 7345], array_column($s['tranches'], 'paye'));
        $this->assertSame(['paye', 'paye', 'partiel'], array_column($s['tranches'], 'statut'));
        $this->assertSame(2, $s['tranches_payees']);
        $this->assertSame(100000 - 77345, $s['reste']);
        $this->assertSame(0, $s['excedent']);
    }

    public function test_un_paiement_superieur_au_du_compte_en_entier_et_donne_un_excedent(): void
    {
        $this->paiementRapproche(1000);
        $this->paiementRapproche(75.50, 'USD', '2026-11-02');

        $s = $this->situation();

        $this->assertSame(107550, $s['paye']);
        $this->assertSame(0, $s['reste']);
        $this->assertSame(7550, $s['excedent']);
        $this->assertSame(3, $s['tranches_payees']);
    }

    public function test_sans_paiement_tout_reste_a_payer(): void
    {
        $s = $this->situation();

        $this->assertSame(100000, $s['attendu']);
        $this->assertSame(100000, $s['reste']);
        $this->assertSame(0, $s['paye']);
        $this->assertSame('0 / 3', $s['tranches_payees'].' / '.$s['tranches_total']);
        $this->assertFalse($s['incomplet']);
    }

    public function test_une_seule_devise(): void
    {
        $this->paiementRapproche(400);

        $s = $this->situation();

        $this->assertSame(60000, $s['reste']);
        $this->assertSame(40000, $s['paye']);
        $this->assertSame(['paye', 'impaye', 'impaye'], array_column($s['tranches'], 'statut'));
        $this->assertSame(1, $s['tranches_payees']);
    }

    public function test_deux_devises_le_cdf_est_converti_au_taux_de_sa_date(): void
    {
        $this->paiementRapproche(400, 'USD', '2026-11-01');
        $this->paiementRapproche(750000, 'CDF', '2026-11-05'); // 750 000 × 0,0004 = 300 USD

        $s = $this->situation();

        $this->assertSame(30000, $s['reste']);
        $this->assertSame(2, $s['tranches_payees']);
    }

    public function test_le_taux_depend_de_la_periode_du_paiement(): void
    {
        TauxChange::where('devise_source', 'CDF')->update(['date_fin' => '2026-12-31']);
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0005, 'date_debut' => '2027-01-01']);

        $this->paiementRapproche(500000, 'CDF', '2026-11-01'); // 200 USD
        $this->paiementRapproche(500000, 'CDF', '2027-02-01'); // 250 USD

        $this->assertSame(45000, $this->situation()['paye']);
    }

    public function test_taux_manquant_le_paiement_est_exclu_et_signale(): void
    {
        $p = $this->paiementRapproche(750000, 'CDF', '2026-11-05');
        TauxChange::query()->delete();

        $s = $this->situation();

        $this->assertSame(0, $s['paye']);
        $this->assertSame(100000, $s['reste']);
        $this->assertCount(1, $s['ecarts']);
        $this->assertTrue($s['ecarts'][0]['paiement']->is($p));
        $this->assertStringContainsString('Taux de change', $s['ecarts'][0]['motif']);
    }

    public function test_les_paiements_non_rapproches_ou_annules_ne_comptent_pas(): void
    {
        $this->paiementRapproche(400, 'USD', '2026-11-01', ['statut_rapprochement' => 'ecart']);
        $this->paiementRapproche(300, 'USD', '2026-11-01', ['statut_rapprochement' => 'non_rapproche']);
        $this->paiementRapproche(300, 'USD', '2026-11-01', ['annule_le' => now(), 'motif_annulation' => 'Erreur']);

        $this->assertSame(0, $this->situation()['paye']);
    }

    public function test_imputation_dans_l_ordre_des_tranches(): void
    {
        $this->paiementRapproche(500); // 400 sur la tranche 1, 100 sur la tranche 2

        $s = $this->situation();

        $this->assertSame(['paye', 'partiel', 'impaye'], array_column($s['tranches'], 'statut'));
        $this->assertSame([40000, 10000, 0], array_column($s['tranches'], 'paye'));
        $this->assertSame(1, $s['tranches_payees']);
    }

    public function test_excedent_et_reste_jamais_negatif(): void
    {
        $this->paiementRapproche(1100);

        $s = $this->situation();

        $this->assertSame(0, $s['reste']);
        $this->assertSame(10000, $s['excedent']);
        $this->assertSame(3, $s['tranches_payees']);
    }

    public function test_frais_connexes_pour_tous_une_faculte_ou_un_auditoire(): void
    {
        $autreFaculte = Faculte::create(['nom' => 'Autre faculté', 'sigle' => 'AF']);
        $autreAuditoire = Auditoire::create(['faculte_id' => $this->faculte->id, 'intitule' => 'Licence 2', 'niveau' => 'L2']);
        $this->connexe('Carte (tous)', 20);
        $this->connexe('Labo (faculté FF)', 30, ['faculte_id' => $this->faculte->id]);
        $this->connexe('Stage (autre faculté)', 50, ['faculte_id' => $autreFaculte->id]);
        $this->connexe('Mémoire (L1)', 40, ['auditoire_id' => $this->auditoire->id]);
        $this->connexe('Mémoire (L2)', 60, ['auditoire_id' => $autreAuditoire->id]);

        $s = $this->situation();

        $this->assertSame(['Carte (tous)', 'Labo (faculté FF)', 'Mémoire (L1)'], array_column($s['connexes'], 'libelle'));
        $this->assertSame(100000 + 9000, $s['attendu']);
    }

    public function test_un_frais_connexe_est_ponctuel_et_d_une_seule_annee(): void
    {
        $this->connexe('Carte', 20);
        $this->connexe('Carte autre année', 99, [], AnneeAcademique::create(['libelle' => '2027-2028', 'debut' => '2027-10-01', 'fin' => '2028-07-31']));

        $this->assertSame(102000, $this->situation()['attendu']);
    }

    public function test_paiement_designant_un_frais_connexe_s_impute_sur_lui(): void
    {
        $c = $this->connexe('Carte', 20);
        $this->paiementRapproche(20, 'USD', '2026-11-01', ['frais_connexe_id' => $c->id]);

        $s = $this->situation();

        $this->assertSame('paye', $s['connexes'][0]['statut']);
        $this->assertSame(0, $s['tranches_payees']); // les tranches ne sont pas entamées
        $this->assertSame(100000, $s['reste']);
    }

    public function test_le_surplus_des_tranches_va_sur_les_frais_connexes_restants(): void
    {
        $this->connexe('Carte', 20);
        $this->paiementRapproche(1010);

        $s = $this->situation();

        $this->assertSame(3, $s['tranches_payees']);
        $this->assertSame(1000, $s['connexes'][0]['paye']);
        $this->assertSame('partiel', $s['connexes'][0]['statut']);
        $this->assertSame(1000, $s['reste']);
    }

    public function test_annee_passee_garde_ses_montants_d_origine(): void
    {
        $passee = AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31']);
        $fraisPasses = $this->fraisPour($passee, $this->auditoire, [250, 250]);
        $this->inscrire($this->etudiant, $passee, $this->auditoire);
        $passee->update(['cloturee' => true]);

        // Les frais de l'année en cours changent : l'année passée ne bouge pas.
        $this->frais->update(['montant_total' => 1200]);
        $this->frais->tranches()->where('numero', 3)->update(['montant' => 500]);

        $situations = app(SituationFinanciere::class)->pourEtudiant($this->etudiant);

        $this->assertSame(120000, $situations->first()['attendu']);
        $this->assertSame(50000, $situations->last()['attendu']);

        $this->expectException(RuntimeException::class);
        $fraisPasses->fresh()->update(['montant_total' => 999]);
    }

    /** Décision de Chadrack : les frais en CDF sont convertis « selon le taux du jour » (le jour du calcul). */
    public function test_frais_en_cdf_convertis_au_taux_du_jour(): void
    {
        $annee = AnneeAcademique::create(['libelle' => '2027-2028', 'debut' => '2027-10-01', 'fin' => '2028-07-31']);
        TauxChange::where('devise_source', 'CDF')->update(['date_fin' => '2027-09-30']);
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0005, 'date_debut' => '2027-10-01']);
        $this->fraisPour($annee, $this->auditoire, [1000000], 'CDF');
        $i = $this->inscrire($this->etudiant, $annee, $this->auditoire);

        $this->travelTo('2027-11-15');

        $this->assertSame(50000, app(SituationFinanciere::class)->pourInscription($i)['attendu']); // 500 USD au taux du jour (0,0005)
    }

    public function test_le_changement_du_taux_du_jour_change_l_attendu_en_cdf_mais_pas_les_paiements_deja_convertis(): void
    {
        $annee = AnneeAcademique::create(['libelle' => '2027-2028', 'debut' => '2027-10-01', 'fin' => '2028-07-31']);
        TauxChange::where('devise_source', 'CDF')->update(['date_fin' => '2027-09-30']);
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0005, 'date_debut' => '2027-10-01', 'date_fin' => '2027-11-30']);
        $this->fraisPour($annee, $this->auditoire, [1000000], 'CDF');
        $i = $this->inscrire($this->etudiant, $annee, $this->auditoire);
        $this->paiementRapproche(500000, 'CDF', '2027-10-20', ['annee_academique_id' => $annee->id]); // payé : 250 USD (taux du 20/10)
        $service = app(SituationFinanciere::class);

        $this->travelTo('2027-11-15');
        $avant = $service->pourInscription($i);

        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0004, 'date_debut' => '2027-12-01']);
        $this->travelTo('2027-12-10');
        $apres = $service->pourInscription($i);

        $this->assertSame(50000, $avant['attendu']);
        $this->assertSame(40000, $apres['attendu']);          // l'attendu suit le taux du jour
        $this->assertSame(25000, $avant['paye']);
        $this->assertSame(25000, $apres['paye']);              // le paiement garde le taux de sa date
        $this->assertSame(25000, $avant['reste']);
        $this->assertSame(15000, $apres['reste']);
    }

    public function test_frais_connexe_en_cdf_converti_au_taux_du_jour(): void
    {
        $this->connexe('Carte CDF', 100000, [], null, 'CDF'); // taux du jour 0,0004 : 40 USD

        $this->assertSame(104000, $this->situation()['attendu']); // 1 000 USD + 40 USD
    }

    public function test_frais_sans_taux_du_jour_signales_et_non_comptes(): void
    {
        $annee = AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31']);
        TauxChange::query()->delete();
        $this->fraisPour($annee, $this->auditoire, [1000000], 'CDF');
        $i = $this->inscrire($this->etudiant, $annee, $this->auditoire);

        $s = app(SituationFinanciere::class)->pourInscription($i);

        $this->assertTrue($s['incomplet']);
        $this->assertSame(0, $s['attendu']);
        $this->assertNotEmpty($s['alertes']);
    }

    public function test_frais_sans_tranche_comptent_comme_une_tranche_unique(): void
    {
        $this->frais->tranches()->delete();

        $s = $this->situation();

        $this->assertSame(1, $s['tranches_total']);
        $this->assertSame(100000, $s['attendu']);
    }

    public function test_paiements_d_un_autre_etudiant_ou_d_une_autre_annee_ignores(): void
    {
        $autre = $this->etudiant('T-002');
        $this->inscrire($autre, $this->annee, $this->auditoire);
        $this->paiementRapproche(400, 'USD', '2026-11-01', ['etudiant_id' => $autre->id]);
        $passee = AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31']);
        $this->paiementRapproche(400, 'USD', '2026-11-01', ['annee_academique_id' => $passee->id]);

        $this->assertSame(0, $this->situation()['paye']);
    }

    public function test_arrondis_au_centime_sans_virgule_flottante(): void
    {
        $this->assertSame(1, Montant::convertir(3125, '0.0004')); // 1,25 centime → 1
        $this->assertSame(2, Montant::convertir(3750, '0.0004')); // 1,5 centime → 2 (demi vers le haut)
        $this->assertSame(4000, Montant::convertir(10000000, '0.0004'));
        $this->assertSame(1999, Montant::enCentimes('19.99'));
        $this->assertSame(1010, Montant::enCentimes(10.1));
        $this->assertSame('1 250,50 USD', Montant::formater(125050));
    }

    public function test_la_somme_de_plusieurs_conversions_reste_exacte(): void
    {
        foreach (range(1, 3) as $i) {
            $this->paiementRapproche(37.5, 'CDF', '2026-11-0'.$i); // 1,5 centime chacun, arrondi à 2
        }

        $this->assertSame(6, $this->situation()['paye']); // chaque conversion est arrondie une fois, puis additionnée
    }
}
