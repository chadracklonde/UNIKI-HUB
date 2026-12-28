<?php

namespace Tests\Feature;

use App\Filament\Resources\Etudiants\Pages\EditEtudiant;
use App\Models\Etudiant;
use App\Models\User;
use App\Services\CompteEtudiant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** F4.1 côté administration : création et réinitialisation d'un compte étudiant, mot de passe temporaire affiché une fois. */
class M4ComptesAdminTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
    }

    public function test_le_super_admin_cree_le_compte_avec_un_mot_de_passe_temporaire(): void
    {
        $admin = $this->utilisateur('super_admin');
        $this->actingAs($admin);

        $page = Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])
            ->assertActionVisible('compteEtudiant')
            ->callAction('compteEtudiant')
            ->assertNotified();
        $motDePasse = $page->get('motDePasseTemporaire');
        $page->assertSee($motDePasse)->assertSee('ne sera plus affiché');

        $etudiant = $this->etudiant->fresh();
        $user = User::findOrFail($etudiant->user_id);
        $this->assertTrue($user->hasRole('etudiant'));
        $this->assertCount(1, $user->roles);
        $this->assertTrue($user->actif);
        $this->assertTrue($user->doit_changer_mot_de_passe);
        $this->assertSame(10, strlen($motDePasse));
        $this->assertNotSame($motDePasse, $user->password);
        $this->assertTrue(password_verify($motDePasse, $user->password));

        // Journal : qui, quoi, pour quel étudiant ; jamais le mot de passe.
        $log = Activity::where('log_name', 'espace_etudiant')->where('description', 'like', 'Compte étudiant créé%')->firstOrFail();
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertSame($etudiant->id, $log->subject_id);
        $this->assertSame('T-001', $log->properties['matricule']);

        // Première connexion : mot de passe temporaire accepté, changement obligatoire.
        auth()->logout();
        $this->flushSession();
        $this->seConnecter('T-001', $motDePasse)->assertRedirect(route('etudiant.accueil'));
        $this->get(route('etudiant.accueil'))->assertRedirect(route('etudiant.mot-de-passe'));
    }

    public function test_le_mot_de_passe_n_est_conserve_nulle_part(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        $page = Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->callAction('compteEtudiant');
        $motDePasse = $page->get('motDePasseTemporaire');
        $this->assertNotEmpty($motDePasse);

        foreach (['users', 'etudiants', 'activity_log', 'parametres', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertStringNotContainsString($motDePasse, json_encode(DB::table($table)->get()), "mot de passe en clair dans $table");
        }
        $this->assertStringNotContainsString($motDePasse, json_encode(session()->all()));
        $this->assertStringNotContainsString($motDePasse, json_encode(\Illuminate\Support\Facades\Cache::get('x') ?? []));

        // Il ne s'affiche qu'une fois : « Masquer » l'efface, et une nouvelle ouverture de la fiche n'a plus rien à montrer.
        $page->callAction('masquerMotDePasse')->assertSet('motDePasseTemporaire', null)->assertDontSee($motDePasse);
        Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->assertSet('motDePasseTemporaire', null)->assertDontSee($motDePasse);
    }

    public function test_la_reinitialisation_remplace_le_mot_de_passe_et_impose_un_nouveau_changement(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $this->actingAs($this->utilisateur('super_admin'));

        $nouveau = Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->callAction('compteEtudiant')->get('motDePasseTemporaire');

        $user->refresh();
        $this->assertSame($user->id, $this->etudiant->fresh()->user_id); // même compte, pas de doublon
        $this->assertSame(1, User::role('etudiant')->count());
        $this->assertTrue($user->doit_changer_mot_de_passe);
        $this->assertFalse(password_verify(self::MOT_DE_PASSE, $user->password));
        $this->assertTrue(password_verify($nouveau, $user->password));
        $this->assertTrue(Activity::where('description', 'like', 'Mot de passe étudiant réinitialisé%')->exists());
        $this->assertDatabaseHas('users', ['id' => $user->id, 'actif' => true]);
    }

    public function test_chaque_reinitialisation_donne_un_mot_de_passe_different_et_aleatoire(): void
    {
        $mots = [];
        for ($i = 0; $i < 30; $i++) {
            $mots[] = CompteEtudiant::genererMotDePasse();
        }
        $this->assertCount(30, array_unique($mots));
        foreach ($mots as $m) {
            $this->assertMatchesRegularExpression('/^[a-zA-Z2-9]{10}$/', $m);
            $this->assertDoesNotMatchRegularExpression('/[0O1lIi]/', $m); // sans caractères ambigus
            $this->assertStringNotContainsString('T-001', $m);
        }
    }

    public function test_seuls_scolarite_et_administrateurs_ont_l_action(): void
    {
        foreach (['comite', 'controle_recus', 'chef_de_service', 'etudiant', 'personnel'] as $role) {
            $this->actingAs($this->utilisateur($role));
            // Ces rôles n'ouvrent pas la fiche (ou n'y voient pas l'action) ; le service refuse de toute façon.
            $this->assertFalse(CompteEtudiant::peutGerer(auth()->user()));
        }
        foreach (['scolarite', 'super_admin', 'service_numerique'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $this->assertTrue(CompteEtudiant::peutGerer(auth()->user()));
            Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->assertActionVisible('compteEtudiant');
        }

        $this->expectException(\DomainException::class);
        app(CompteEtudiant::class)->creerOuReinitialiser($this->etudiant, $this->utilisateur('comite'));
    }

    public function test_la_scolarite_et_le_service_numerique_creent_puis_reinitialisent_le_compte(): void
    {
        foreach (['scolarite', 'service_numerique'] as $role) {
            $this->etudiant->forceFill(['user_id' => null])->save();
            User::role('etudiant')->delete();
            $acteur = $this->utilisateur($role);
            $this->actingAs($acteur);

            $page = Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])
                ->assertActionVisible('compteEtudiant')
                ->callAction('compteEtudiant')->assertNotified();
            $premier = $page->get('motDePasseTemporaire');
            $this->assertSame(10, strlen($premier));
            $this->assertTrue(password_verify($premier, User::findOrFail($this->etudiant->fresh()->user_id)->password));

            $page = Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->callAction('compteEtudiant');
            $second = $page->get('motDePasseTemporaire');
            $this->assertNotSame($premier, $second);
            $user = User::findOrFail($this->etudiant->fresh()->user_id);
            $this->assertTrue(password_verify($second, $user->password));
            $this->assertFalse(password_verify($premier, $user->password));
            $this->assertTrue($user->doit_changer_mot_de_passe);

            // Journal : l'acteur est tracé ; jamais un mot de passe, ni en base ni dans la page rechargée.
            $this->assertTrue(Activity::where('log_name', 'espace_etudiant')->where('causer_id', $acteur->id)->where('description', 'like', 'Compte étudiant créé%')->exists());
            $this->assertTrue(Activity::where('log_name', 'espace_etudiant')->where('causer_id', $acteur->id)->where('description', 'like', 'Mot de passe étudiant réinitialisé%')->exists());
            foreach (['users', 'etudiants', 'activity_log', 'sessions'] as $table) {
                $contenu = json_encode(DB::table($table)->get());
                $this->assertStringNotContainsString($premier, $contenu);
                $this->assertStringNotContainsString($second, $contenu);
            }
            Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->assertSet('motDePasseTemporaire', null)->assertDontSee($second);
        }
    }

    public function test_aucune_action_de_compte_pour_comite_controle_et_chef_de_service(): void
    {
        foreach (['comite', 'controle_recus', 'chef_de_service'] as $role) {
            $this->actingAs($this->utilisateur($role))->get('/admin/etudiants/'.$this->etudiant->getRouteKey().'/edit')->assertForbidden();
        }
    }

    public function test_aucune_creation_en_masse_et_un_seul_etudiant_par_appel(): void
    {
        $this->etudiant('T-002');
        $this->etudiant('T-003');
        $this->actingAs($this->utilisateur('super_admin'));
        Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->callAction('compteEtudiant');

        $this->assertSame(1, User::role('etudiant')->count());
        $this->assertSame(1, Etudiant::whereNotNull('user_id')->count());
    }

    public function test_un_compte_lie_qui_porte_d_autres_roles_n_est_pas_reinitialise_ici(): void
    {
        $admin = $this->utilisateur('super_admin');
        $this->etudiant->update(['user_id' => $admin->id]);
        $ancien = $admin->password;

        $this->actingAs($admin);
        $page = Livewire::test(EditEtudiant::class, ['record' => $this->etudiant->getRouteKey()])->callAction('compteEtudiant')->assertNotified();
        $page->assertSet('motDePasseTemporaire', null);
        $this->assertSame($ancien, $admin->fresh()->password);
        $this->assertFalse($admin->fresh()->doit_changer_mot_de_passe);
    }

    public function test_une_fiche_archivee_n_obtient_pas_de_compte(): void
    {
        $this->etudiant->delete();
        $this->expectException(\DomainException::class);
        app(CompteEtudiant::class)->creerOuReinitialiser($this->etudiant->fresh() ?? Etudiant::withTrashed()->find($this->etudiant->id));
    }

    public function test_la_commande_du_service_numerique_cree_un_compte_et_affiche_le_mot_de_passe_une_fois(): void
    {
        $this->artisan('etudiants:compte', ['matricule' => 'T-001'])
            ->expectsOutputToContain('Compte créé pour T-001')
            ->expectsOutputToContain('Mot de passe temporaire')
            ->assertExitCode(0);
        $this->assertNotNull($this->etudiant->fresh()->user_id);
        $this->assertTrue(User::find($this->etudiant->fresh()->user_id)->doit_changer_mot_de_passe);
        $this->assertTrue(Activity::where('description', 'like', 'Compte étudiant créé%')->get()->contains(fn ($a) => $a->properties['canal'] === 'ligne de commande'));

        $this->artisan('etudiants:compte', ['matricule' => 'INCONNU'])->assertExitCode(1);
    }
}
