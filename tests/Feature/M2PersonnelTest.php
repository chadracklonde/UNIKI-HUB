<?php

namespace Tests\Feature;

use App\Exports\ExportPersonnel;
use App\Filament\Resources\CategoriesPersonnel\Pages\CreateCategoriePersonnel;
use App\Filament\Resources\Personnels\Pages\CreatePersonnel;
use App\Filament\Resources\Personnels\Pages\ListPersonnels;
use App\Filament\Resources\StatutsPersonnel\Pages\CreateStatutPersonnel;
use App\Models\CategoriePersonnel;
use App\Models\Faculte;
use App\Models\Parametre;
use App\Models\Personnel;
use App\Models\Service;
use App\Models\StatutPersonnel;
use App\Models\User;
use App\Support\MatriculePersonnel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Données fictives uniquement. */
class M2PersonnelTest extends TestCase
{
    use RefreshDatabase;

    private CategoriePersonnel $enseignant;
    private CategoriePersonnel $administratif;
    private Service $scolarite;
    private Service $finances;
    private Faculte $faculte;
    private StatutPersonnel $statut;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->enseignant = CategoriePersonnel::create(['libelle' => 'Enseignant fictif', 'prefixe_matricule' => 'ENS', 'groupe' => 'scientifique']);
        $this->administratif = CategoriePersonnel::create(['libelle' => 'Agent fictif', 'prefixe_matricule' => 'ADM', 'groupe' => 'administratif']);
        $this->scolarite = Service::create(['nom' => 'Service fictif A', 'sigle' => 'SFA']);
        $this->finances = Service::create(['nom' => 'Service fictif B', 'sigle' => 'SFB']);
        $this->faculte = Faculte::create(['nom' => 'Faculté fictive', 'sigle' => 'FF']);
        $this->statut = StatutPersonnel::create(['libelle' => 'Statut fictif']);
    }

    private function utilisateur(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function fiche(string $matricule, ?CategoriePersonnel $cat = null, ?Service $service = null, array $extra = []): Personnel
    {
        return Personnel::create($extra + [
            'matricule' => $matricule, 'nom' => 'Nom'.$matricule, 'sexe' => 'M',
            'categorie_personnel_id' => ($cat ?? $this->enseignant)->id,
            'service_id' => $service?->id, 'statut_personnel_id' => $this->statut->id,
            'fonction' => 'Fonction fictive',
        ]);
    }

    private function chefDe(Service $service): User
    {
        $chef = $this->utilisateur('chef_de_service');
        $this->fiche('CHEF-'.$service->id, $this->administratif, $service, ['user_id' => $chef->id]);

        return $chef;
    }

    // ---- Accès par rôle ----

    public function test_super_admin_et_comite_voient_la_liste_generale(): void
    {
        $this->fiche('P1', null, $this->scolarite);
        $this->fiche('P2', null, $this->finances);

        foreach (['super_admin', 'comite'] as $role) {
            $this->actingAs($this->utilisateur($role));
            Livewire::test(ListPersonnels::class)->assertCanSeeTableRecords(Personnel::all());
        }
    }

    public function test_le_chef_de_service_ne_voit_que_son_service(): void
    {
        $a = $this->fiche('P1', null, $this->scolarite);
        $b = $this->fiche('P2', null, $this->finances);
        $this->actingAs($this->chefDe($this->scolarite));

        $this->get('/admin/personnels')->assertOk();
        Livewire::test(ListPersonnels::class)
            ->assertCanSeeTableRecords([$a])
            ->assertCanNotSeeTableRecords([$b]);
        $this->get("/admin/personnels/{$a->id}")->assertOk();
        $this->get("/admin/personnels/{$b->id}")->assertNotFound();
    }

    public function test_chef_de_service_sans_fiche_ne_voit_rien(): void
    {
        $this->fiche('P1', null, $this->scolarite);
        $this->actingAs($this->utilisateur('chef_de_service'));

        Livewire::test(ListPersonnels::class)->assertCountTableRecords(0);
    }

    public function test_comite_et_chef_sont_en_lecture_seule(): void
    {
        $p = $this->fiche('P1', null, $this->scolarite);

        foreach ([$this->utilisateur('comite'), $this->chefDe($this->scolarite)] as $u) {
            $this->actingAs($u);
            $this->get('/admin/personnels/create')->assertForbidden();
            $this->get("/admin/personnels/{$p->id}/edit")->assertForbidden();
            $this->get("/admin/personnels/{$p->id}")->assertOk();
        }
    }

    public function test_comite_et_chef_n_ont_ni_parametrage_ni_etudiants(): void
    {
        foreach ([$this->utilisateur('comite'), $this->utilisateur('chef_de_service')] as $u) {
            $this->actingAs($u);
            foreach (['facultes', 'services', 'categories-personnel', 'statuts-personnel', 'parametres', 'users', 'frais', 'etudiants'] as $page) {
                $this->get("/admin/{$page}")->assertForbidden();
            }
        }
    }

    public function test_scolarite_et_etudiant_n_ont_pas_acces_au_personnel(): void
    {
        $p = $this->fiche('P1', null, $this->scolarite);

        foreach (['scolarite', 'etudiant', 'personnel', 'controle_recus'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $this->get('/admin/personnels')->assertForbidden();
            $this->assertContains($this->get("/admin/personnels/{$p->id}")->getStatusCode(), [403, 404]); // jamais la fiche
        }
    }

    // ---- Matricule ----

    public function test_matricule_genere_avec_le_prefixe_de_la_categorie(): void
    {
        Parametre::where('cle', 'matricule_personnel_format')->update(['valeur' => '{PREFIXE}-{SEQ:4}']);

        $this->assertSame('ENS-0001', MatriculePersonnel::generer($this->enseignant));
        $this->fiche('ENS-0001');
        $this->assertSame('ENS-0002', MatriculePersonnel::generer($this->enseignant));
        $this->assertSame('ADM-0001', MatriculePersonnel::generer($this->administratif)); // compteur propre à chaque préfixe
    }

    public function test_format_configurable_avec_annee(): void
    {
        Parametre::where('cle', 'matricule_personnel_format')->update(['valeur' => 'UK/{ANNEE}/{PREFIXE}/{SEQ:3}']);

        $this->assertSame('UK/2024/ENS/001', MatriculePersonnel::generer($this->enseignant, 2024));
    }

    public function test_sans_format_ou_format_invalide_aucun_matricule_genere(): void
    {
        $this->assertNull(MatriculePersonnel::generer($this->enseignant));

        Parametre::where('cle', 'matricule_personnel_format')->update(['valeur' => '{PREFIXE}-XX']);
        $this->assertNull(MatriculePersonnel::generer($this->enseignant));
    }

    public function test_le_compteur_compte_aussi_les_fiches_archivees(): void
    {
        Parametre::where('cle', 'matricule_personnel_format')->update(['valeur' => '{PREFIXE}-{SEQ:4}']);
        $this->fiche('ENS-0007')->delete();

        $this->assertSame('ENS-0008', MatriculePersonnel::generer($this->enseignant));
    }

    public function test_creation_avec_matricule_genere_ou_saisi(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        Parametre::where('cle', 'matricule_personnel_format')->update(['valeur' => '{PREFIXE}-{SEQ:4}']);

        Livewire::test(CreatePersonnel::class)
            ->fillForm(['nom' => 'Fictif', 'sexe' => 'F', 'categorie_personnel_id' => $this->enseignant->id, 'service_id' => $this->scolarite->id])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('personnels', ['nom' => 'Fictif', 'matricule' => 'ENS-0001']);

        Livewire::test(CreatePersonnel::class)
            ->fillForm(['matricule' => 'MANUEL-1', 'nom' => 'Autre', 'sexe' => 'M', 'categorie_personnel_id' => $this->administratif->id, 'faculte_id' => $this->faculte->id])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('personnels', ['nom' => 'Autre', 'matricule' => 'MANUEL-1']);
    }

    public function test_matricule_obligatoire_sans_format_et_unique(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        $base = ['nom' => 'Fictif', 'sexe' => 'F', 'categorie_personnel_id' => $this->enseignant->id, 'service_id' => $this->scolarite->id];

        Livewire::test(CreatePersonnel::class)->fillForm($base)->call('create')->assertHasFormErrors(['matricule' => 'required']);

        $this->fiche('DOUBLON');
        Livewire::test(CreatePersonnel::class)->fillForm($base + ['matricule' => 'DOUBLON'])->call('create')->assertHasFormErrors(['matricule' => 'unique']);

        $this->expectException(QueryException::class);
        $this->fiche('DOUBLON'); // l'unicité est aussi garantie par la base
    }

    public function test_rattachement_service_ou_faculte_obligatoire(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(CreatePersonnel::class)
            ->fillForm(['matricule' => 'X1', 'nom' => 'Fictif', 'sexe' => 'F', 'categorie_personnel_id' => $this->enseignant->id])
            ->call('create')->assertHasFormErrors(['service_id' => 'required', 'faculte_id' => 'required']);
    }

    // ---- Catégories ajoutées à la volée, filtres et statistiques ----

    public function test_categorie_ajoutee_a_la_volee_suivie_par_filtres_et_statistiques(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(CreateCategoriePersonnel::class)
            ->fillForm(['libelle' => 'Chercheur fictif', 'prefixe_matricule' => 'CHR', 'groupe' => 'scientifique', 'actif' => true])
            ->call('create')->assertHasNoFormErrors();
        $chercheur = CategoriePersonnel::where('prefixe_matricule', 'CHR')->firstOrFail();

        $a = $this->fiche('A1', $this->enseignant, $this->scolarite);
        $b = $this->fiche('A2', $chercheur, $this->scolarite);
        $c = $this->fiche('A3', $this->administratif, $this->scolarite);

        Livewire::test(ListPersonnels::class)
            ->filterTable('categorie_personnel_id', $chercheur->id)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $c])
            ->removeTableFilters()
            ->filterTable('groupe', 'scientifique')->assertCanSeeTableRecords([$a, $b])->assertCanNotSeeTableRecords([$c]);

        $this->assertSame(2, Personnel::effectifsParGroupe()['scientifique']);
        $this->assertSame(1, Personnel::effectifsParGroupe()['administratif']);
        $this->assertSame(1, Personnel::effectifsParCategorie()['Chercheur fictif']);
        $this->assertSame(2, Personnel::duGroupe('scientifique')->count());
    }

    public function test_les_autres_filtres(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        $autre = StatutPersonnel::create(['libelle' => 'Autre statut fictif']);
        $a = $this->fiche('F1', null, $this->scolarite, ['sexe' => 'F']);
        $b = $this->fiche('F2', null, $this->finances, ['statut_personnel_id' => $autre->id]);
        $c = $this->fiche('F3', null, null, ['faculte_id' => $this->faculte->id]);

        Livewire::test(ListPersonnels::class)
            ->filterTable('service_id', $this->finances->id)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $c])
            ->removeTableFilters()->filterTable('faculte_id', $this->faculte->id)->assertCanSeeTableRecords([$c])->assertCanNotSeeTableRecords([$a, $b])
            ->removeTableFilters()->filterTable('statut_personnel_id', $autre->id)->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $c])
            ->removeTableFilters()->filterTable('sexe', 'F')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b, $c]);
    }

    public function test_les_statuts_sont_parametres_par_le_super_admin_et_non_fournis_par_defaut(): void
    {
        $this->assertSame(1, StatutPersonnel::count()); // seulement celui du test : le semis n'en invente aucun
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(CreateStatutPersonnel::class)->fillForm(['libelle' => 'Nouveau statut fictif', 'actif' => true])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('statuts_personnel', ['libelle' => 'Nouveau statut fictif']);
    }

    // ---- Journal, archivage ----

    public function test_les_modifications_sont_journalisees(): void
    {
        $admin = $this->utilisateur('super_admin');
        $this->actingAs($admin);
        $p = $this->fiche('J1', null, $this->scolarite);
        $p->update(['fonction' => 'Nouvelle fonction fictive']);

        $this->assertTrue(Activity::where('subject_type', Personnel::class)->where('subject_id', $p->id)->where('event', 'updated')->exists());
        $this->assertSame($admin->id, Activity::where('subject_type', Personnel::class)->where('event', 'updated')->latest('id')->value('causer_id'));
    }

    public function test_archivage_et_restauration(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        $p = $this->fiche('AR1', null, $this->scolarite);

        Livewire::test(ListPersonnels::class)->callTableAction('delete', $p);
        $this->assertSoftDeleted('personnels', ['id' => $p->id]);
        Livewire::test(ListPersonnels::class)->assertCanNotSeeTableRecords([$p]);

        Livewire::test(ListPersonnels::class)->filterTable('trashed', true)->callTableAction('restore', $p);
        $this->assertNull($p->fresh()->deleted_at);
        $this->assertSame(1, Personnel::effectifsParGroupe()->sum());
    }

    // ---- Export ----

    public function test_export_par_service_pour_le_chef_limite_a_son_service(): void
    {
        $this->fiche('E1', null, $this->scolarite);
        $this->fiche('E2', null, $this->finances);
        $this->actingAs($this->chefDe($this->scolarite));
        Excel::fake();

        Livewire::test(ListPersonnels::class)->callAction('exporter')->assertHasNoActionErrors();

        Excel::assertDownloaded('personnel-'.now()->format('Y-m-d').'.xlsx', function (ExportPersonnel $export) {
            $matricules = $export->query()->get()->pluck('matricule')->all();

            return in_array('E1', $matricules) && ! in_array('E2', $matricules);
        });
    }

    public function test_export_general_et_par_service_pour_le_comite(): void
    {
        $this->fiche('E1', null, $this->scolarite);
        $this->fiche('E2', null, $this->finances);
        $this->actingAs($this->utilisateur('comite'));
        Excel::fake();

        Livewire::test(ListPersonnels::class)->callAction('exporter', ['service_id' => null]);
        Excel::assertDownloaded('personnel-'.now()->format('Y-m-d').'.xlsx', fn (ExportPersonnel $e) => $e->query()->count() === 2);

        Livewire::test(ListPersonnels::class)->callAction('exporter', ['service_id' => $this->finances->id]);
        Excel::assertDownloaded('personnel-'.now()->format('Y-m-d').'.xlsx', fn (ExportPersonnel $e) => $e->query()->pluck('matricule')->all() === ['E2']);
    }

    public function test_le_contenu_de_l_export(): void
    {
        $p = $this->fiche('E1', null, $this->scolarite);
        $export = new ExportPersonnel(Personnel::query());
        $ligne = $export->map($export->query()->first());

        $this->assertSame('E1', $ligne[0]);
        $this->assertContains('Statut fictif', $ligne);
        $this->assertContains('Scientifique', $ligne);
        $this->assertContains('Service fictif A', $ligne);
        $this->assertCount(count($export->headings()), $ligne);
    }

    // ---- Pages ----

    public function test_toutes_les_pages_du_personnel_s_affichent(): void
    {
        $p = $this->fiche('PG1', null, $this->scolarite);
        $this->actingAs($this->utilisateur('super_admin'));

        foreach (['personnels', 'personnels/create', "personnels/{$p->id}", "personnels/{$p->id}/edit", 'statuts-personnel', 'statuts-personnel/create'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
    }
}
