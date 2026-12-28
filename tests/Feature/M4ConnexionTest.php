<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** F4.1 : connexion de l'espace étudiant, limitation des tentatives, accès par rôle. Données fictives. */
class M4ConnexionTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        RateLimiter::clear('x');
    }

    public function test_la_page_de_connexion_s_affiche_en_francais_avec_un_jeton_csrf(): void
    {
        $this->get(route('etudiant.connexion'))
            ->assertOk()
            ->assertSee('Matricule')->assertSee('Mot de passe')->assertSee('Se connecter')
            ->assertSee('name="_token"', false)
            ->assertSee('autocomplete="current-password"', false);
    }

    public function test_connexion_reussie_par_matricule_et_journal(): void
    {
        $user = $this->avecCompte($this->etudiant);

        $this->seConnecter('T-001')->assertRedirect(route('etudiant.accueil'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('etudiant.accueil'))->assertOk()->assertSee('NomT-001');
        $this->assertTrue(Activity::where('description', 'Connexion')->where('causer_id', $user->id)->exists());
    }

    public function test_diplomes_et_abandons_gardent_l_acces_les_archives_non(): void
    {
        $this->avecCompte($this->etudiant);
        foreach (['diplome', 'abandon', 'non_reinscrit'] as $statut) {
            $this->etudiant->update(['statut' => $statut]);
            $this->seConnecter('T-001')->assertRedirect(route('etudiant.accueil'));
            $this->get(route('etudiant.accueil'))->assertOk();
            $this->post(route('etudiant.deconnexion'));
        }
        $this->etudiant->delete(); // archivée
        $this->seConnecter('T-001')->assertSessionHas('erreur', 'Matricule ou mot de passe incorrect.');
    }

    public function test_le_matricule_est_reconnu_sans_tenir_compte_de_la_casse_ni_des_espaces(): void
    {
        $this->avecCompte($this->etudiant);
        $this->seConnecter('  t-001 ')->assertRedirect(route('etudiant.accueil'));
    }

    public function test_un_mot_de_passe_temporaire_force_le_changement_avant_toute_page(): void
    {
        $this->avecCompte($this->etudiant, doitChanger: true);
        $this->seConnecter('T-001');

        foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer'] as $route) {
            $this->get(route($route))->assertRedirect(route('etudiant.mot-de-passe'));
        }
        $this->get(route('etudiant.mot-de-passe'))->assertOk()->assertSee('Choisissez votre mot de passe');
    }

    public function test_mauvais_mot_de_passe_et_matricule_inconnu_donnent_le_meme_message(): void
    {
        $this->avecCompte($this->etudiant);

        $r1 = $this->seConnecter('T-001', 'mauvais-mot-de-passe');
        $r2 = $this->seConnecter('INCONNU-999', 'mauvais-mot-de-passe');
        $r3 = $this->seConnecter('INCONNU-999', self::MOT_DE_PASSE);

        foreach ([$r1, $r2, $r3] as $r) {
            $r->assertRedirect();
            $this->assertSame('Matricule ou mot de passe incorrect.', session('erreur'));
        }
        $this->assertGuest();
    }

    public function test_une_fiche_sans_compte_ne_se_distingue_pas_d_un_matricule_inconnu(): void
    {
        $this->seConnecter('T-001', 'nimporte-quoi')->assertRedirect(); // la fiche existe mais n'a pas de compte
        $this->assertSame('Matricule ou mot de passe incorrect.', session('erreur'));
        $this->assertGuest();
    }

    public function test_un_compte_desactive_ne_se_connecte_pas(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $user->update(['actif' => false]);

        $this->seConnecter('T-001', 'mauvais')->assertRedirect();
        $this->assertSame('Matricule ou mot de passe incorrect.', session('erreur')); // rien n'est révélé sans le bon mot de passe
        $this->seConnecter('T-001');
        $this->assertStringContainsString('désactivé', session('erreur'));
        $this->assertGuest();
    }

    public function test_un_compte_desactive_en_cours_de_session_est_deconnecte(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $this->seConnecter('T-001');
        $user->update(['actif' => false]);
        $this->app['auth']->forgetGuards(); // comme à la requête suivante : l'utilisateur est relu en base

        $this->get(route('etudiant.accueil'))->assertRedirect(route('etudiant.connexion'));
        $this->assertGuest();
    }

    public function test_un_compte_du_role_etudiant_sans_fiche_voit_un_message_clair(): void
    {
        $orphelin = $this->utilisateur('etudiant');

        foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer'] as $route) {
            $this->actingAs($orphelin)->get(route($route))->assertForbidden()->assertSee('non rattaché à une fiche', false)->assertSee('scolarité');
        }
    }

    public function test_une_fiche_archivee_n_ouvre_plus_l_espace(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $this->etudiant->delete(); // archivage (suppression douce)

        $this->actingAs($user)->get(route('etudiant.accueil'))->assertForbidden()->assertSee('non rattaché');
        $this->post(route('etudiant.deconnexion'));
        $this->seConnecter('T-001');
        $this->assertGuest();
    }

    public function test_un_compte_qui_n_a_pas_le_role_etudiant_ne_se_connecte_pas_par_matricule(): void
    {
        $admin = $this->utilisateur('super_admin');
        $admin->update(['password' => self::MOT_DE_PASSE]);
        $this->etudiant->update(['user_id' => $admin->id]);

        $this->seConnecter('T-001');
        $this->assertGuest();
        $this->assertSame('Matricule ou mot de passe incorrect.', session('erreur'));
    }

    public function test_limitation_des_tentatives_par_matricule(): void
    {
        $this->avecCompte($this->etudiant);

        for ($i = 0; $i < 5; $i++) {
            $this->seConnecter('T-001', 'faux-'.$i);
            $this->assertSame('Matricule ou mot de passe incorrect.', session('erreur'));
        }
        // 6e essai : même avec le BON mot de passe, la connexion est bloquée.
        $this->seConnecter('T-001')->assertRedirect();
        $this->assertStringContainsString('Trop de tentatives', session('erreur'));
        $this->assertGuest();
        $this->assertTrue(Activity::where('description', 'like', 'Connexion bloquée%')->exists());
    }

    public function test_le_blocage_s_applique_aussi_a_un_matricule_inexistant(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->seConnecter('FANTOME-1', 'faux');
        }
        $this->seConnecter('FANTOME-1', 'faux');
        $this->assertStringContainsString('Trop de tentatives', session('erreur')); // même comportement qu'un vrai matricule
    }

    public function test_limitation_par_adresse_ip_quel_que_soit_le_matricule(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->seConnecter('MAT-'.$i, 'faux');
        }
        $this->seConnecter('MAT-NEUF', 'faux');
        $this->assertStringContainsString('Trop de tentatives', session('erreur'));
    }

    public function test_deconnexion_et_journal(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $this->seConnecter('T-001');

        $this->post(route('etudiant.deconnexion'))->assertRedirect(route('etudiant.connexion'));
        $this->assertGuest();
        $this->get(route('etudiant.accueil'))->assertRedirect(route('etudiant.connexion'));
        $this->assertTrue(Activity::where('description', 'Déconnexion')->where('causer_id', $user->id)->exists());
    }

    public function test_pages_et_connexion_sans_session_redirigent_vers_la_connexion_etudiante(): void
    {
        foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer', 'etudiant.mot-de-passe'] as $route) {
            $this->get(route($route))->assertRedirect(route('etudiant.connexion'));
        }
        $this->post(route('etudiant.deposer.envoyer'))->assertRedirect(route('etudiant.connexion'));
        $this->get(route('etudiant.recu-officiel', 1))->assertRedirect(route('etudiant.connexion'));
    }

    public function test_les_roles_de_l_administration_sont_refuses_dans_l_espace_etudiant(): void
    {
        foreach (['super_admin', 'comite', 'service_numerique', 'scolarite', 'controle_recus', 'chef_de_service', 'personnel'] as $role) {
            $user = $this->utilisateur($role);
            foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer', 'etudiant.mot-de-passe'] as $route) {
                $this->actingAs($user)->get(route($route))->assertForbidden();
            }
            $this->actingAs($user)->post(route('etudiant.deposer.envoyer'), [])->assertForbidden();
        }
    }

    public function test_l_etudiant_n_entre_ni_dans_l_administration_ni_dans_les_ecrans_d_un_autre_role(): void
    {
        $user = $this->avecCompte($this->etudiant);
        foreach (['/admin', '/admin/etudiants', '/admin/paiements', '/admin/recus', '/admin/ecarts', '/admin/users', '/admin/frais'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_les_pages_de_l_espace_ne_sont_pas_mises_en_cache_et_portent_les_entetes_de_securite(): void
    {
        $this->avecCompte($this->etudiant);
        $r = $this->get(route('etudiant.connexion'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $r->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("script-src 'none'", $r->headers->get('Content-Security-Policy'));
    }

    public function test_les_mots_de_passe_sont_hachés_et_jamais_ecrits_dans_le_journal(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $this->assertNotSame(self::MOT_DE_PASSE, $user->fresh()->password);
        $this->assertTrue(password_verify(self::MOT_DE_PASSE, $user->fresh()->password));

        $user->update(['password' => 'Autre-mot-de-passe-77', 'name' => 'Nouveau nom']);
        $journal = Activity::all()->map(fn ($a) => json_encode($a->properties))->implode(' ');
        $this->assertStringNotContainsString('$2y$', $journal);
        $this->assertStringNotContainsString('remember_token', $journal);
    }

    public function test_changement_de_mot_de_passe_journalise_et_fin_de_l_obligation(): void
    {
        $user = $this->avecCompte($this->etudiant, doitChanger: true);
        $this->seConnecter('T-001');

        // Mauvais mot de passe actuel, mot de passe trop court, identique à l'ancien, égal au matricule
        $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => 'faux', 'nouveau_mot_de_passe' => 'Nouveau-mdp-2027', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-2027'])
            ->assertSessionHasErrors('mot_de_passe_actuel');
        $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe' => 'court1', 'nouveau_mot_de_passe_confirmation' => 'court1'])
            ->assertSessionHasErrors('nouveau_mot_de_passe');
        $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe_confirmation' => self::MOT_DE_PASSE])
            ->assertSessionHasErrors('nouveau_mot_de_passe');
        $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe' => 'Nouveau-mdp-2027', 'nouveau_mot_de_passe_confirmation' => 'different'])
            ->assertSessionHasErrors('nouveau_mot_de_passe');
        $this->assertTrue($user->fresh()->doit_changer_mot_de_passe);

        $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe' => 'Nouveau-mdp-2027', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-2027'])
            ->assertRedirect(route('etudiant.accueil'));

        $this->assertFalse($user->fresh()->doit_changer_mot_de_passe);
        $this->assertTrue(password_verify('Nouveau-mdp-2027', $user->fresh()->password));
        $this->assertTrue(Activity::where('description', 'Changement de mot de passe')->where('causer_id', $user->id)->exists());
        $this->get(route('etudiant.accueil'))->assertOk();
    }

    public function test_les_tentatives_de_changement_de_mot_de_passe_sont_limitees(): void
    {
        $user = $this->avecCompte($this->etudiant);
        $this->actingAs($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => 'faux', 'nouveau_mot_de_passe' => 'Nouveau-mdp-2027', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-2027']);
        }
        $this->post(route('etudiant.mot-de-passe.changer'), ['mot_de_passe_actuel' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe' => 'Nouveau-mdp-2027', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-2027']);
        $this->assertTrue(password_verify(self::MOT_DE_PASSE, $user->fresh()->password)); // pas changé
    }
}
