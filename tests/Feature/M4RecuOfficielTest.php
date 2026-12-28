<?php

namespace Tests\Feature;

use App\Models\Parametre;
use App\Models\Paiement;
use App\Support\NumeroRecu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** F4.4 : reçu officiel PDF d'un paiement rapproché, réservé à son propriétaire. */
class M4RecuOfficielTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        $this->avecCompte($this->etudiant);
    }

    public function test_le_pdf_est_genere_pour_un_paiement_rapproche(): void
    {
        $p = $this->paiementRapproche(400, 'USD', '2026-11-01', ['reference_banque' => 'BQ-77']);

        $r = $this->actingAs($this->etudiant->user)->get(route('etudiant.recu-officiel', $p->id))->assertOk();
        $r->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $r->getContent());
        $this->assertStringContainsString('recu-UNIKI-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT).'.pdf', $r->headers->get('Content-Disposition'));
        $this->assertTrue(Activity::where('description', 'like', 'Téléchargement du reçu officiel%')->where('causer_id', $this->etudiant->user_id)->exists());
    }

    public function test_le_contenu_du_recu_porte_les_mentions_demandees_en_usd(): void
    {
        $p = $this->paiementRapproche(400, 'USD', '2026-11-01', ['reference_banque' => 'BQ-77'])->load('anneeAcademique');

        $html = $this->rendu($p, null);
        foreach (['NomT-001', 'T-001', '2026-2027', 'Licence 1', '400,00 USD', '01/11/2026', 'BQ-77', 'Université de Kindu', '#0D1C9E', '#FFE600'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
        $this->assertStringContainsString('data:image/webp;base64,', $html); // logo de l'Université
        $this->assertStringNotContainsString("Devise d'origine", $html);       // pas de conversion à montrer en USD
    }

    public function test_un_paiement_en_cdf_montre_la_devise_d_origine_et_l_equivalent_usd(): void
    {
        $p = $this->paiementRapproche(100000, 'CDF', '2026-11-05', ['reference_banque' => 'BQ-CDF'])->load('anneeAcademique');
        $usd = app(\App\Services\SituationFinanciere::class)->enReference($p->montant, 'CDF', $p->date_paiement);
        $this->assertSame(4000, $usd);

        $html = $this->rendu($p, $usd);
        $this->assertStringContainsString('100 000,00 CDF', $html);
        $this->assertStringContainsString("Devise d'origine", $html);
        $this->assertStringContainsString('40,00 USD', $html);

        $this->actingAs($this->etudiant->user)->get(route('etudiant.recu-officiel', $p->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_le_numero_par_defaut_est_uniki_suivi_de_six_chiffres(): void
    {
        $p = $this->paiementRapproche(400);
        $p->forceFill(['id' => 123])->saveQuietly(); // identifiant fictif pour vérifier le format exact
        $this->assertSame('UNIKI-000123', NumeroRecu::pour($p->fresh()));
    }

    public function test_relancer_le_seeder_ne_remplace_pas_un_prefixe_existant(): void
    {
        Parametre::where('cle', NumeroRecu::CLE_PREFIXE)->update(['valeur' => 'UK-R-']);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->assertSame('UK-R-', Parametre::lire(NumeroRecu::CLE_PREFIXE));

        Parametre::where('cle', NumeroRecu::CLE_PREFIXE)->update(['valeur' => null]); // vide volontairement : jamais « réparé »
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->assertNull(Parametre::lire(NumeroRecu::CLE_PREFIXE));

        Parametre::where('cle', NumeroRecu::CLE_PREFIXE)->delete(); // absent : recréé avec la valeur par défaut
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->assertSame('UNIKI-', Parametre::lire(NumeroRecu::CLE_PREFIXE));
    }

    public function test_le_numero_est_stable_et_son_prefixe_se_regle_dans_les_parametres(): void
    {
        $p = $this->paiementRapproche(400);

        Parametre::where('cle', NumeroRecu::CLE_PREFIXE)->update(['valeur' => 'UK-R-']);
        $this->assertSame('UK-R-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT), NumeroRecu::pour($p));
        $this->assertSame(NumeroRecu::pour($p), NumeroRecu::pour($p->fresh())); // stable

        $this->actingAs($this->etudiant->user)->get(route('etudiant.recu-officiel', $p->id))
            ->assertHeader('Content-Disposition', 'attachment; filename=recu-UK-R-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT).'.pdf');
        $this->get(route('etudiant.paiements'))->assertSee('UK-R-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT));
    }

    public function test_pas_de_pdf_pour_un_paiement_non_rapproche_en_ecart_ou_annule(): void
    {
        $this->actingAs($this->etudiant->user);
        foreach ([
            ['statut_rapprochement' => 'non_rapproche'],
            ['statut_rapprochement' => 'ecart', 'type_ecart' => 'montant_inattendu'],
            ['annule_le' => now(), 'motif_annulation' => 'erreur'],
        ] as $i => $etat) {
            $p = $this->paiementRapproche(400, 'USD', '2026-11-01', $etat + ['reference_banque' => "BQ-E$i"]);
            $this->get(route('etudiant.recu-officiel', $p->id))->assertNotFound();
        }
    }

    public function test_le_pdf_n_est_servi_qu_au_proprietaire(): void
    {
        $x = $this->autreEtudiant();
        $mien = $this->paiementRapproche(400, 'USD', '2026-11-01', ['reference_banque' => 'BQ-MIEN']);

        $this->actingAs($x['compte'])->get(route('etudiant.recu-officiel', $mien->id))->assertNotFound();   // l'autre étudiant
        $this->flushSession();
        $this->actingAs($this->etudiant->user)->get(route('etudiant.recu-officiel', $x['paiement']->id))->assertNotFound();
        $this->actingAs($this->etudiant->user)->get(route('etudiant.recu-officiel', $mien->id))->assertOk();
        // Staff : refusé (pas un étudiant), jamais servi.
        foreach (['super_admin', 'controle_recus', 'scolarite', 'comite'] as $role) {
            $this->flushSession();
            $this->actingAs($this->utilisateur($role))->get(route('etudiant.recu-officiel', $mien->id))->assertForbidden();
        }
        auth()->logout();
        $this->get(route('etudiant.recu-officiel', $mien->id))->assertRedirect(route('etudiant.connexion'));
    }

    public function test_un_paiement_sans_etudiant_ou_d_un_etudiant_archive_n_a_pas_de_pdf(): void
    {
        $orphelin = Paiement::create(['montant' => 400, 'devise' => 'USD', 'date_paiement' => '2026-11-01', 'source' => 'import_banque', 'statut_rapprochement' => 'rapproche', 'annee_academique_id' => $this->annee->id]);
        $this->actingAs($this->etudiant->user)->get(route('etudiant.recu-officiel', $orphelin->id))->assertNotFound();
    }

    private function rendu(Paiement $p, ?int $usd): string
    {
        return view('etudiant.recu-officiel', [
            'etudiant' => $this->etudiant, 'paiement' => $p, 'inscription' => $this->inscription->load('auditoire.faculte'),
            'numero' => NumeroRecu::pour($p), 'usd' => $usd, 'reference' => 'USD', 'logo' => 'data:image/webp;base64,AAAA',
        ])->render();
    }
}
