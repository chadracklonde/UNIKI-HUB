<?php

namespace Tests\Feature;

use App\Models\Paiement;
use App\Services\SituationFinanciere;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Migration qui supprime l'écart « montant inattendu » (décision de Chadrack). Données fictives uniquement. */
class M3MigrationEcartTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    private function migrer(): void
    {
        (require base_path('database/migrations/2027_01_12_000001_supprimer_ecart_montant_inattendu.php'))->up();
    }

    public function test_les_anciens_montants_inattendus_redeviennent_rapproches_et_comptent(): void
    {
        $this->preparerDonneesFinancieres();
        $ancien = $this->paiementRapproche(123, 'USD', '2026-11-02', ['reference_banque' => 'A1', 'statut_rapprochement' => 'ecart', 'type_ecart' => 'montant_inattendu', 'motif_ecart' => 'Montant 123,00 USD : ne correspond à aucune tranche.']);
        $sansEtudiant = $this->paiementRapproche(50, 'USD', '2026-11-02', ['reference_banque' => 'A2', 'etudiant_id' => null, 'annee_academique_id' => null, 'statut_rapprochement' => 'ecart', 'type_ecart' => 'montant_inattendu']);
        $autreEcart = $this->paiementRapproche(60, 'USD', '2026-11-02', ['reference_banque' => 'A3', 'statut_rapprochement' => 'ecart', 'type_ecart' => 'taux_manquant', 'motif_ecart' => 'Taux manquant']);
        $this->assertSame(0, app(SituationFinanciere::class)->pourInscription($this->inscription)['paye']);

        $this->migrer();

        $ancien->refresh();
        $this->assertSame('rapproche', $ancien->statut_rapprochement);
        $this->assertNull($ancien->type_ecart);
        $this->assertNull($ancien->motif_ecart);
        $this->assertSame(12300, app(SituationFinanciere::class)->pourInscription($this->inscription)['paye']);

        $sansEtudiant->refresh();
        $this->assertSame(['ecart', 'sans_etudiant'], [$sansEtudiant->statut_rapprochement, $sansEtudiant->type_ecart]);

        $autreEcart->refresh();
        $this->assertSame(['ecart', 'taux_manquant', 'Taux manquant'], [$autreEcart->statut_rapprochement, $autreEcart->type_ecart, $autreEcart->motif_ecart]);

        // Le changement est journalisé (qui : la migration, avant et après).
        $ligne = DB::table('activity_log')->where('subject_type', Paiement::class)->where('subject_id', $ancien->id)->where('description', 'updated')->latest('id')->first();
        $this->assertNotNull($ligne);
        $this->assertStringContainsString('montant_inattendu', $ligne->properties);
        $this->assertStringContainsString('rapproche', $ligne->properties);
        $this->assertSame(0, DB::table('paiements')->where('type_ecart', 'montant_inattendu')->count());
    }

    public function test_la_migration_traite_tous_les_paiements_meme_au_dela_d_un_lot(): void
    {
        $this->preparerDonneesFinancieres();
        foreach (range(1, 450) as $i) {
            $this->paiementRapproche(10, 'USD', '2026-11-02', ['reference_banque' => "L$i", 'statut_rapprochement' => 'ecart', 'type_ecart' => 'montant_inattendu']);
        }

        $this->migrer();

        $this->assertSame(0, Paiement::where('type_ecart', 'montant_inattendu')->count());
        $this->assertSame(450, Paiement::where('statut_rapprochement', 'rapproche')->count());
    }
}
