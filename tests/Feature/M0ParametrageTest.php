<?php

namespace Tests\Feature;

use App\Filament\Resources\Facultes\Pages\CreateFaculte;
use App\Filament\Resources\Frais\Pages\CreateFrais;
use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Departement;
use App\Models\Faculte;
use App\Models\Frais;
use App\Models\FraisConnexe;
use App\Models\Promotion;
use App\Models\TauxChange;
use App\Models\Tranche;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Données fictives uniquement. */
class M0ParametrageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function utilisateur(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function auditoire(): Auditoire
    {
        $f = Faculte::create(['nom' => 'Faculté fictive', 'sigle' => 'FF']);

        return Auditoire::create(['faculte_id' => $f->id, 'intitule' => 'Auditoire fictif', 'niveau' => 'L1']);
    }

    private function annee(bool $cloturee = false, string $libelle = '2026-2027'): AnneeAcademique
    {
        return AnneeAcademique::create(['libelle' => $libelle, 'debut' => '2026-10-01', 'fin' => '2027-07-31', 'cloturee' => $cloturee]);
    }

    private function frais(AnneeAcademique $annee, Auditoire $aud, float $total = 300): Frais
    {
        return Frais::create(['annee_academique_id' => $annee->id, 'auditoire_id' => $aud->id, 'libelle' => 'Frais académiques', 'montant_total' => $total, 'devise' => 'USD']);
    }

    public function test_visiteur_non_connecte_est_redirige(): void
    {
        $this->get('/admin')->assertRedirect();
    }

    public function test_etudiant_et_comite_n_accedent_pas_au_panneau(): void
    {
        $this->actingAs($this->utilisateur('etudiant'))->get('/admin')->assertForbidden();
    }

    public function test_le_super_admin_accede_au_panneau(): void
    {
        $this->actingAs($this->utilisateur('super_admin'))->get('/admin')->assertOk();
    }

    public function test_toutes_les_pages_de_parametrage_s_affichent(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        foreach (['facultes', 'departements', 'auditoires', 'promotions', 'annees-academiques', 'services', 'categories-personnel', 'devises', 'taux-changes', 'frais', 'frais-connexes', 'parametres', 'users'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
            if ($page !== 'parametres') {
                $this->get("/admin/{$page}/create")->assertOk();
            }
        }
    }

    public function test_compte_desactive_n_accede_pas_au_panneau(): void
    {
        $u = $this->utilisateur('super_admin');
        $u->update(['actif' => false]);
        $this->actingAs($u)->get('/admin')->assertForbidden();
    }

    public function test_le_super_admin_ajoute_une_faculte_et_la_modification_est_journalisee(): void
    {
        $admin = $this->utilisateur('super_admin');
        $this->actingAs($admin);

        Livewire::test(CreateFaculte::class)
            ->fillForm(['nom' => 'Faculté fictive', 'sigle' => 'FF', 'actif' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $faculte = Faculte::firstOrFail();
        $faculte->update(['nom' => 'Nouveau nom fictif']);

        $log = Activity::where('subject_type', Faculte::class)->where('event', 'updated')->firstOrFail();
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame('Nouveau nom fictif', $log->attribute_changes['attributes']['nom'] ?? $log->properties['attributes']['nom']);
    }

    public function test_les_tranches_doivent_egaler_le_montant_total(): void
    {
        $frais = $this->frais($this->annee(), $this->auditoire(), 300);
        Tranche::create(['frais_id' => $frais->id, 'numero' => 1, 'montant' => 100]);
        $this->assertFalse($frais->fresh()->tranchesSontCoherentes());

        Tranche::create(['frais_id' => $frais->id, 'numero' => 2, 'montant' => 200]);
        $this->assertTrue($frais->fresh()->tranchesSontCoherentes());
    }

    public function test_le_formulaire_refuse_des_tranches_incoherentes(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        $annee = $this->annee();
        $aud = $this->auditoire();

        $donnees = fn (float $t2) => [
            'annee_academique_id' => $annee->id,
            'auditoire_id' => $aud->id,
            'libelle' => 'Frais académiques',
            'montant_total' => 300,
            'devise' => 'USD',
            'tranches' => [
                ['numero' => 1, 'montant' => 100],
                ['numero' => 2, 'montant' => $t2],
            ],
        ];

        Livewire::test(CreateFrais::class)->fillForm($donnees(150))->call('create')->assertHasFormErrors(['tranches']);
        $this->assertSame(0, Frais::count());

        Livewire::test(CreateFrais::class)->fillForm($donnees(200))->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, Frais::count());
    }

    public function test_annee_cloturee_garde_ses_montants(): void
    {
        $aud = $this->auditoire();
        $annee = $this->annee();
        $frais = $this->frais($annee, $aud);
        $tranche = Tranche::create(['frais_id' => $frais->id, 'numero' => 1, 'montant' => 300]);
        $connexe = FraisConnexe::create(['annee_academique_id' => $annee->id, 'libelle' => 'Carte', 'montant' => 5, 'devise' => 'USD']);

        $annee->update(['cloturee' => true]);

        foreach ([
            fn () => $frais->fresh()->update(['montant_total' => 999]),
            fn () => $tranche->fresh()->update(['montant' => 1]),
            fn () => $connexe->fresh()->update(['montant' => 1]),
            fn () => $this->frais($annee->fresh(), $aud),
        ] as $modif) {
            try {
                $modif();
                $this->fail('Une modification sur une année clôturée aurait dû être refusée.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('clôturée', $e->getMessage());
            }
        }

        $this->assertSame('300.00', $frais->fresh()->montant_total);
    }

    public function test_une_nouvelle_annee_peut_avoir_un_autre_montant_sans_toucher_au_passe(): void
    {
        $aud = $this->auditoire();
        $ancienne = $this->annee(true, '2025-2026');
        // Frais d'origine créé avant la clôture.
        $ancienne->update(['cloturee' => false]);
        $ancien = $this->frais($ancienne, $aud, 250);
        $ancienne->update(['cloturee' => true]);

        $nouveau = $this->frais($this->annee(false, '2026-2027'), $aud, 300);

        $this->assertSame('250.00', $ancien->fresh()->montant_total);
        $this->assertSame('300.00', $nouveau->montant_total);
    }

    public function test_une_seule_annee_en_cours(): void
    {
        $a = $this->annee(false, '2025-2026');
        $a->update(['en_cours' => true]);
        $b = $this->annee(false, '2026-2027');
        $b->update(['en_cours' => true]);

        $this->assertFalse($a->fresh()->en_cours);
        $this->assertTrue($b->fresh()->en_cours);
    }

    public function test_le_taux_de_change_depend_de_la_periode(): void
    {
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0004, 'date_debut' => '2026-10-01', 'date_fin' => '2026-12-31']);
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0005, 'date_debut' => '2027-01-01']);

        $this->assertEquals(0.0004, TauxChange::pour('CDF', 'USD', '2026-11-15'));
        $this->assertEquals(0.0005, TauxChange::pour('CDF', 'USD', '2027-03-01'));
        $this->assertNull(TauxChange::pour('CDF', 'USD', '2026-09-01'));
    }

    public function test_facultes_departements_et_auditoires(): void
    {
        $med = Faculte::create(['nom' => 'Faculté fictive A', 'sigle' => 'FA']);
        $droit = Faculte::create(['nom' => 'Faculté fictive B', 'sigle' => 'FB']);
        $dep = Departement::create(['faculte_id' => $med->id, 'nom' => 'Département fictif']);

        // Premiers niveaux : directement sous la faculté, sans département.
        $l1 = Auditoire::create(['faculte_id' => $med->id, 'intitule' => 'Licence 1', 'niveau' => 'L1', 'ordre' => 1]);
        $l2 = Auditoire::create(['faculte_id' => $med->id, 'intitule' => 'Licence 2', 'niveau' => 'L2', 'ordre' => 2]);
        // Niveaux suivants : sous un département.
        $l3 = Auditoire::create(['faculte_id' => $med->id, 'departement_id' => $dep->id, 'intitule' => 'Licence 3', 'niveau' => 'L3', 'ordre' => 3]);

        $this->assertNull($l1->departement_id);
        $this->assertSame('FA – Licence 1', $l1->libelle_complet);
        $this->assertSame('FA – Licence 3 (Département fictif)', $l3->libelle_complet);
        $this->assertNotSame($l1->id, $l2->id);

        $this->expectException(\InvalidArgumentException::class);
        Auditoire::create(['faculte_id' => $droit->id, 'departement_id' => $dep->id, 'intitule' => 'Licence 3', 'niveau' => 'L3']);
    }

    public function test_une_promotion_est_liee_a_un_auditoire(): void
    {
        $aud = $this->auditoire();
        $promo = Promotion::create(['auditoire_id' => $aud->id, 'libelle' => 'Promotion fictive']);

        $this->assertTrue($promo->auditoire->is($aud));
        $this->assertSame(1, $aud->promotions()->count());
    }

    public function test_le_seeder_ne_cree_aucune_donnee_metier(): void
    {
        $this->assertSame(0, Faculte::count());
        $this->assertSame(0, Auditoire::count());
        $this->assertSame(8, \Spatie\Permission\Models\Role::count());
    }
}
