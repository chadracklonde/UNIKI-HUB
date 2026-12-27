<?php

namespace Tests\Feature;

use App\Filament\Resources\Etudiants\Pages\CreateEtudiant;
use App\Filament\Resources\Etudiants\Pages\ListEtudiants;
use App\Filament\Support\ChoixAuditoire;
use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Models\Parametre;
use App\Models\User;
use App\Support\Matricule;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Données fictives uniquement. */
class M1EtudiantsTest extends TestCase
{
    use RefreshDatabase;

    private Faculte $faculte;
    private Departement $dep;
    private Auditoire $l1;
    private Auditoire $l3;
    private AnneeAcademique $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->faculte = Faculte::create(['nom' => 'Faculté fictive', 'sigle' => 'FF']);
        $this->dep = Departement::create(['faculte_id' => $this->faculte->id, 'nom' => 'Département fictif']);
        $this->l1 = Auditoire::create(['faculte_id' => $this->faculte->id, 'intitule' => 'Licence 1', 'niveau' => 'L1', 'ordre' => 1]);
        $this->l3 = Auditoire::create(['faculte_id' => $this->faculte->id, 'departement_id' => $this->dep->id, 'intitule' => 'Licence 3', 'niveau' => 'L3', 'ordre' => 3]);
        $this->annee = AnneeAcademique::create(['libelle' => '2026-2027', 'debut' => '2026-10-01', 'fin' => '2027-07-31', 'en_cours' => true]);
    }

    private function utilisateur(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    public function test_la_scolarite_voit_les_etudiants_mais_pas_le_parametrage(): void
    {
        $this->actingAs($this->utilisateur('scolarite'));

        $this->get('/admin/etudiants')->assertOk();
        $this->get('/admin/facultes')->assertForbidden();
        $this->get('/admin/frais')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
    }

    public function test_un_etudiant_n_accede_pas_au_panneau(): void
    {
        $this->actingAs($this->utilisateur('etudiant'))->get('/admin/etudiants')->assertForbidden();
    }

    public function test_choix_en_cascade_faculte_departement_auditoire(): void
    {
        // Sans département : seulement les auditoires rattachés directement à la faculté.
        $this->assertSame([$this->l1->id], array_keys(ChoixAuditoire::auditoires($this->faculte->id, null)));
        // Avec département : ceux du département et ceux de la faculté.
        $this->assertEqualsCanonicalizing([$this->l1->id, $this->l3->id], array_keys(ChoixAuditoire::auditoires($this->faculte->id, $this->dep->id)));
        // Sans faculté : rien.
        $this->assertSame([], ChoixAuditoire::auditoires(null, null));
    }

    public function test_creation_d_un_etudiant_avec_sa_premiere_inscription(): void
    {
        $this->actingAs($this->utilisateur('scolarite'));

        Livewire::test(CreateEtudiant::class)
            ->fillForm([
                'matricule' => 'EX-0001', 'nom' => 'Exemple', 'postnom' => 'Un', 'prenom' => 'Étudiant', 'sexe' => 'F',
                'statut' => 'inscrit', 'annee_academique_id' => $this->annee->id,
                'faculte_id' => $this->faculte->id, 'auditoire_id' => $this->l1->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $e = Etudiant::firstOrFail();
        $this->assertSame('EX-0001', $e->matricule);
        $this->assertSame($this->l1->id, $e->derniereInscription->auditoire_id);
        $this->assertSame(1, $e->inscriptions()->count());
    }

    public function test_matricule_obligatoire_sans_format_defini(): void
    {
        $this->actingAs($this->utilisateur('scolarite'));

        Livewire::test(CreateEtudiant::class)
            ->fillForm(['nom' => 'Exemple', 'sexe' => 'M', 'annee_academique_id' => $this->annee->id, 'faculte_id' => $this->faculte->id, 'auditoire_id' => $this->l1->id])
            ->call('create')
            ->assertHasFormErrors(['matricule' => 'required']);
    }

    public function test_matricule_genere_selon_le_format_configurable(): void
    {
        Parametre::where('cle', 'matricule_etudiant_format')->update(['valeur' => '{SIGLE}-{ANNEE}-{SEQ:4}']);
        $this->actingAs($this->utilisateur('scolarite'));

        foreach (['Un', 'Deux'] as $nom) {
            Livewire::test(CreateEtudiant::class)
                ->fillForm(['nom' => $nom, 'sexe' => 'M', 'annee_academique_id' => $this->annee->id, 'faculte_id' => $this->faculte->id, 'auditoire_id' => $this->l1->id])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        $this->assertSame(['FF-2026-0001', 'FF-2026-0002'], Etudiant::orderBy('id')->pluck('matricule')->all());
    }

    public function test_format_sans_compteur_est_ignore(): void
    {
        Parametre::where('cle', 'matricule_etudiant_format')->update(['valeur' => '{SIGLE}-{ANNEE}']);
        $this->assertNull(Matricule::generer('FF', 2026));
    }

    public function test_le_matricule_est_unique(): void
    {
        Etudiant::create(['matricule' => 'EX-0001', 'nom' => 'Exemple', 'sexe' => 'M']);

        $this->expectException(QueryException::class);
        Etudiant::create(['matricule' => 'EX-0001', 'nom' => 'Autre', 'sexe' => 'F']);
    }

    public function test_une_seule_inscription_par_annee_et_historique(): void
    {
        $e = Etudiant::create(['matricule' => 'EX-0001', 'nom' => 'Exemple', 'sexe' => 'M']);
        $n1 = AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31']);

        $e->inscriptions()->create(['annee_academique_id' => $n1->id, 'auditoire_id' => $this->l1->id]);
        $e->inscriptions()->create(['annee_academique_id' => $this->annee->id, 'auditoire_id' => $this->l3->id]);

        $this->assertSame(2, $e->inscriptions()->count());
        $this->assertSame($this->l3->id, $e->derniereInscription->auditoire_id);

        $this->expectException(QueryException::class);
        $e->inscriptions()->create(['annee_academique_id' => $this->annee->id, 'auditoire_id' => $this->l1->id]);
    }

    public function test_archivage_et_restauration(): void
    {
        $e = Etudiant::create(['matricule' => 'EX-0001', 'nom' => 'Exemple', 'sexe' => 'M']);
        $e->delete();

        $this->assertSame(0, Etudiant::count());
        $this->assertSame(1, Etudiant::onlyTrashed()->count());
        $e->restore();
        $this->assertSame(1, Etudiant::count());
    }

    public function test_les_modifications_d_un_etudiant_sont_journalisees(): void
    {
        $admin = $this->utilisateur('scolarite');
        $this->actingAs($admin);
        $e = Etudiant::create(['matricule' => 'EX-0001', 'nom' => 'Exemple', 'sexe' => 'M']);
        $e->update(['statut' => 'abandon']);

        $this->assertDatabaseHas('activity_log', ['subject_type' => Etudiant::class, 'subject_id' => $e->id, 'event' => 'updated', 'causer_id' => $admin->id]);
    }

    public function test_liste_et_filtres_s_affichent(): void
    {
        $this->actingAs($this->utilisateur('scolarite'));
        $e = Etudiant::create(['matricule' => 'EX-0001', 'nom' => 'Exemple', 'sexe' => 'F', 'province_origine' => 'Maniema']);
        $e->inscriptions()->create(['annee_academique_id' => $this->annee->id, 'auditoire_id' => $this->l1->id]);
        Etudiant::create(['matricule' => 'EX-0002', 'nom' => 'Autre', 'sexe' => 'M']);

        Livewire::test(ListEtudiants::class)
            ->assertCanSeeTableRecords(Etudiant::all())
            ->filterTable('statut', 'inscrit')
            ->filterTable('inscription', ['faculte_id' => $this->faculte->id, 'annee_academique_id' => $this->annee->id])
            ->assertCanSeeTableRecords([$e])
            ->assertCountTableRecords(1);
    }
}
