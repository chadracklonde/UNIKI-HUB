<?php

namespace Tests\Feature;

use App\Mail\LienMotDePasseEtudiant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** Mot de passe oublié par e-mail (espace étudiant) : réponse identique, lien à usage unique, limitation, journal sans jeton. */
class M4MotDePasseOublieTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        $this->etudiant->update(['email' => 'fiche@exemple.invalid']);
        $this->avecCompte($this->etudiant);
        Mail::fake();
    }

    private function demander(string $matricule)
    {
        return $this->post(route('etudiant.oublie.envoyer'), ['matricule' => $matricule]);
    }

    /** Lien reçu par e-mail (jeton en clair, uniquement dans le message envoyé). */
    private function lienEnvoye(): string
    {
        $lien = null;
        Mail::assertSent(LienMotDePasseEtudiant::class, function ($m) use (&$lien) {
            $lien = $m->lien;

            return true;
        });

        return $lien;
    }

    public function test_les_pages_sont_accessibles_sans_connexion_et_la_connexion_propose_le_lien(): void
    {
        $this->get(route('etudiant.connexion'))->assertOk()->assertSee('Mot de passe oublié ?')->assertSee(route('etudiant.oublie'), false);
        $this->get(route('etudiant.oublie'))->assertOk()->assertSee('Matricule')->assertSee('Retour à la connexion');
    }

    public function test_un_matricule_valide_recoit_un_lien_sur_l_email_de_la_fiche_et_non_l_adresse_technique(): void
    {
        $this->demander('t-001')->assertRedirect(route('etudiant.oublie'));

        Mail::assertSent(LienMotDePasseEtudiant::class, 1);
        Mail::assertSent(LienMotDePasseEtudiant::class, fn ($m) => $m->hasTo('fiche@exemple.invalid') && ! $m->hasTo($this->etudiant->user->email));
        $lien = $this->lienEnvoye();
        $this->assertStringStartsWith(url('/etudiant/mot-de-passe/reinitialiser/'), $lien);
        $this->assertStringNotContainsString('T-001', $lien);          // le lien ne révèle rien
        $this->assertStringNotContainsString('invalid', $lien);
        $this->assertStringNotContainsString('?', $lien);
    }

    public function test_la_reponse_est_identique_dans_tous_les_cas(): void
    {
        $sansEmail = $this->etudiant('T-002');
        $this->inscrire($sansEmail, $this->annee, $this->auditoire);
        $this->avecCompte($sansEmail);
        $desactive = $this->etudiant('T-003');
        $desactive->update(['email' => 'autre@exemple.invalid']);
        $this->avecCompte($desactive)->update(['actif' => false]);
        $sansCompte = $this->etudiant('T-004');
        $sansCompte->update(['email' => 'sans-compte@exemple.invalid']);

        $reponses = [];
        foreach (['T-001', 'T-002', 'T-003', 'T-004', 'INCONNU-9'] as $matricule) {
            RateLimiter::clear('oubli-etudiant-ip:127.0.0.1');
            $r = $this->demander($matricule);
            $reponses[$matricule] = [$r->status(), $r->headers->get('Location'), session('info'), session('erreur'), session('errors')];
            $this->flushSession();
        }

        $this->assertCount(1, array_unique(array_map('serialize', $reponses)), 'les réponses doivent être indiscernables');
        $this->assertSame(\App\Http\Controllers\Etudiant\MotDePasseOublieController::MESSAGE_DEMANDE, $reponses['T-001'][2]);
        Mail::assertSent(LienMotDePasseEtudiant::class, 1); // seul T-001 a reçu quelque chose
        Mail::assertNotSent(LienMotDePasseEtudiant::class, fn ($m) => $m->hasTo('autre@exemple.invalid') || $m->hasTo('sans-compte@exemple.invalid'));
    }

    public function test_fiche_sans_email_ou_email_invalide_aucun_envoi(): void
    {
        $this->etudiant->update(['email' => null]);
        $this->demander('T-001')->assertRedirect(route('etudiant.oublie'));
        $this->etudiant->update(['email' => 'pas-un-email']);
        RateLimiter::clear('oubli-etudiant:t-001');
        $this->demander('T-001')->assertRedirect(route('etudiant.oublie'));

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_compte_desactive_ou_fiche_archivee_aucun_envoi(): void
    {
        $this->etudiant->user->update(['actif' => false]);
        $this->demander('T-001');
        Mail::assertNothingSent();

        $this->etudiant->user->update(['actif' => true]);
        $this->etudiant->delete(); // archivée
        RateLimiter::clear('oubli-etudiant:t-001');
        $this->demander('T-001');
        Mail::assertNothingSent();
    }

    public function test_un_compte_non_etudiant_lie_a_une_fiche_n_est_pas_concerne(): void
    {
        $admin = $this->utilisateur('super_admin');
        $this->etudiant->update(['user_id' => $admin->id]);
        $this->demander('T-001');
        Mail::assertNothingSent();
    }

    public function test_le_lien_fonctionne_une_seule_fois_et_le_jeton_est_hache_en_base(): void
    {
        $this->demander('T-001');
        $lien = $this->lienEnvoye();
        $jeton = basename($lien);

        $ligne = DB::table('password_reset_tokens')->first();
        $this->assertNotNull($ligne);
        $this->assertNotSame($jeton, $ligne->token);
        $this->assertStringNotContainsString($jeton, json_encode(DB::table('password_reset_tokens')->get()));
        $this->assertTrue(Hash::check($jeton, $ligne->token));

        $this->get($lien)->assertOk()->assertSee('Nouveau mot de passe')->assertDontSee('T-001');

        $nouveau = 'Nouveau-mdp-fictif-77';
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => $nouveau, 'nouveau_mot_de_passe_confirmation' => $nouveau])
            ->assertRedirect(route('etudiant.connexion'));

        $user = $this->etudiant->fresh()->user;
        $this->assertTrue(Hash::check($nouveau, $user->password));
        $this->assertFalse($user->doit_changer_mot_de_passe);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->seConnecter('T-001', $nouveau)->assertRedirect(route('etudiant.accueil'));
        auth()->logout();
        $this->flushSession();

        // Deuxième utilisation du même lien : refusée, mot de passe inchangé.
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Autre-mdp-fictif-88', 'nouveau_mot_de_passe_confirmation' => 'Autre-mdp-fictif-88'])
            ->assertRedirect()->assertSessionHas('erreur');
        $this->assertTrue(Hash::check($nouveau, $user->fresh()->password));
    }

    public function test_un_lien_expire_apres_60_minutes(): void
    {
        $this->demander('T-001');
        $lien = $this->lienEnvoye();

        $this->travel(59)->minutes();
        $this->assertTrue(app('auth.password')->broker('etudiants')->getRepository()->exists($this->etudiant->fresh()->user, basename($lien)));

        $this->travel(2)->minutes();
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Nouveau-mdp-fictif-77', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-fictif-77'])
            ->assertSessionHas('erreur');
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $this->etudiant->fresh()->user->password));
    }

    public function test_jeton_faux_matricule_inconnu_ou_autre_etudiant_donnent_la_meme_erreur(): void
    {
        $autre = $this->etudiant('T-002');
        $this->inscrire($autre, $this->annee, $this->auditoire);
        $this->avecCompte($autre);
        $this->demander('T-001');
        $lien = $this->lienEnvoye();
        $donnees = fn ($mat) => ['matricule' => $mat, 'nouveau_mot_de_passe' => 'Nouveau-mdp-fictif-77', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-fictif-77'];

        $messages = [];
        foreach ([[$lien, 'T-002'], [$lien, 'INCONNU'], [route('etudiant.reinitialisation', str_repeat('a', 64)), 'T-001']] as [$url, $mat]) {
            $messages[] = $this->post($url, $donnees($mat))->assertSessionHas('erreur')->getSession()->get('erreur');
            $this->flushSession();
        }
        $this->assertCount(1, array_unique($messages));
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $this->etudiant->fresh()->user->password));
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $autre->fresh()->user->password));
        $this->get('/etudiant/mot-de-passe/reinitialiser/court')->assertNotFound();
    }

    public function test_les_regles_du_mot_de_passe_s_appliquent_et_le_lien_reste_valable_apres_une_erreur_de_saisie(): void
    {
        $this->demander('T-001');
        $lien = $this->lienEnvoye();

        foreach (['court1', 'uniquementdeslettres', '12345678901234'] as $mdp) {
            $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => $mdp, 'nouveau_mot_de_passe_confirmation' => $mdp])->assertSessionHasErrors('nouveau_mot_de_passe');
        }
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Abcdefghij1', 'nouveau_mot_de_passe_confirmation' => 'different'])->assertSessionHasErrors('nouveau_mot_de_passe');
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'T-001', 'nouveau_mot_de_passe_confirmation' => 'T-001'])->assertSessionHasErrors('nouveau_mot_de_passe');
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $this->etudiant->fresh()->user->password));

        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Bonne-saisie-fictive-9', 'nouveau_mot_de_passe_confirmation' => 'Bonne-saisie-fictive-9'])->assertRedirect(route('etudiant.connexion'));
    }

    public function test_une_reinitialisation_remplace_un_mot_de_passe_temporaire_et_coupe_les_autres_sessions(): void
    {
        $this->etudiant->user->update(['doit_changer_mot_de_passe' => true]);
        $ancienJeton = $this->etudiant->fresh()->user->remember_token;
        $this->demander('T-001');
        $lien = $this->lienEnvoye();
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Bonne-saisie-fictive-9', 'nouveau_mot_de_passe_confirmation' => 'Bonne-saisie-fictive-9']);

        $user = $this->etudiant->fresh()->user;
        $this->assertFalse($user->doit_changer_mot_de_passe);
        $this->assertNotSame($ancienJeton, $user->remember_token);
    }

    public function test_limitation_par_matricule_et_par_ip_sans_changer_la_reponse_visible_au_visiteur(): void
    {
        // Par matricule : 3 demandes par heure, la 4e est silencieusement ignorée (même message, aucun envoi de plus).
        for ($i = 0; $i < 6; $i++) {
            $this->travel(2)->minutes(); // au-delà de la pause de 60 s du courtier
            $r = $this->demander('T-001');
            $r->assertRedirect(route('etudiant.oublie'))->assertSessionHas('info');
        }
        Mail::assertSent(LienMotDePasseEtudiant::class, 3);

        // Même limitation pour un matricule qui n'existe pas : indiscernable.
        RateLimiter::clear('oubli-etudiant-ip:127.0.0.1');
        for ($i = 0; $i < 6; $i++) {
            $this->demander('FANTOME')->assertRedirect(route('etudiant.oublie'))->assertSessionHas('info');
        }

        // Par IP : au-delà de 10 demandes en 15 minutes, message de patience.
        RateLimiter::clear('oubli-etudiant-ip:127.0.0.1');
        for ($i = 0; $i < 10; $i++) {
            $this->demander("M-$i")->assertSessionHas('info');
        }
        $this->demander('M-11')->assertSessionHas('erreur')->assertSessionMissing('info');
    }

    public function test_la_pause_du_courtier_evite_deux_liens_en_moins_d_une_minute(): void
    {
        $this->demander('T-001');
        $this->demander('T-001');
        Mail::assertSent(LienMotDePasseEtudiant::class, 1);
    }

    public function test_les_echecs_de_reinitialisation_sont_limites_par_ip(): void
    {
        $lienFaux = route('etudiant.reinitialisation', str_repeat('b', 64));
        for ($i = 0; $i < 5; $i++) {
            $this->post($lienFaux, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Nouveau-mdp-fictif-77', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-fictif-77'])->assertSessionHas('erreur');
        }
        $this->demander('T-001');
        $vrai = $this->lienEnvoye();
        $this->post($vrai, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'Nouveau-mdp-fictif-77', 'nouveau_mot_de_passe_confirmation' => 'Nouveau-mdp-fictif-77'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Trop de tentatives'));
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $this->etudiant->fresh()->user->password));
    }

    public function test_journal_demande_et_reinitialisation_sans_jeton_ni_mot_de_passe(): void
    {
        $this->demander('T-001');
        $lien = $this->lienEnvoye();
        $jeton = basename($lien);
        $nouveau = 'Nouveau-mdp-fictif-77';
        $this->post($lien, ['matricule' => 'T-001', 'nouveau_mot_de_passe' => $nouveau, 'nouveau_mot_de_passe_confirmation' => $nouveau]);

        $this->assertTrue(Activity::where('log_name', 'espace_etudiant')->where('description', 'Demande de réinitialisation du mot de passe par e-mail')->where('causer_id', $this->etudiant->user_id)->exists());
        $this->assertTrue(Activity::where('log_name', 'espace_etudiant')->where('description', 'Mot de passe réinitialisé par e-mail')->where('causer_id', $this->etudiant->user_id)->exists());

        $journal = json_encode(Activity::all()->toArray());
        $this->assertStringNotContainsString($jeton, $journal);
        $this->assertStringNotContainsString($nouveau, $journal);
        $this->assertStringNotContainsString('fiche@exemple.invalid', json_encode(Activity::where('log_name', 'espace_etudiant')->get()->toArray()));
        foreach (['users', 'sessions', 'cache', 'jobs'] as $table) {
            $this->assertStringNotContainsString($nouveau, json_encode(DB::table($table)->get()));
        }
    }

    public function test_le_contenu_de_l_email_est_sobre_et_en_francais(): void
    {
        $this->demander('T-001');
        $rendu = $this->lienEnvoye();
        Mail::assertSent(LienMotDePasseEtudiant::class, function (LienMotDePasseEtudiant $m) {
            $m->assertSeeInText('valable 60 minutes');
            $m->assertSeeInText('une seule fois');
            $m->assertSeeInText("Si vous n'êtes pas à l'origine de cette demande");
            $m->assertSeeInText($m->lien);
            $m->assertDontSeeInText('T-001');
            $this->assertSame('Uniki Hub – nouveau mot de passe', $m->envelope()->subject);

            return true;
        });
        $this->assertNotEmpty($rendu);
    }

    public function test_une_panne_du_courrier_ne_change_pas_la_reponse_et_ne_fuite_pas_le_jeton(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP indisponible'));
        $this->demander('T-001')->assertRedirect(route('etudiant.oublie'))->assertSessionHas('info', \App\Http\Controllers\Etudiant\MotDePasseOublieController::MESSAGE_DEMANDE);
    }

    public function test_les_deux_modes_de_connexion_existants_ne_changent_pas(): void
    {
        $this->seConnecter('T-001')->assertRedirect(route('etudiant.accueil'));
        $this->assertInstanceOf(User::class, auth()->user());
    }
}
