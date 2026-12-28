<?php

namespace Tests\Feature;

use App\Imports\ImportEtudiants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** Messages de validation et d'erreur en français (fichiers lang/fr). Données fictives uniquement. */
class MessagesFrancaisTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    private const MOTS_ANGLAIS = ['/\bThe\b/', '/\bfield\b/', '/\bmust\b/', '/\bis required\b/', '/\balready\b/', '/\bplease\b/i', '/\binvalid\b/i', '/\bkilobytes\b/'];

    public function test_la_langue_de_l_application_est_le_francais(): void
    {
        $this->assertSame('fr', app()->getLocale());
        $this->assertSame('fr', config('app.fallback_locale'));
    }

    public function test_chaque_cle_du_framework_a_son_equivalent_francais(): void
    {
        $en = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $fr = require lang_path('fr/validation.php');

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($fr))), 'Clés de validation sans traduction française');
        foreach (['auth', 'passwords', 'pagination'] as $fichier) {
            $enF = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$fichier}.php");
            $frF = require lang_path("fr/{$fichier}.php");
            $this->assertSame([], array_values(array_diff(array_keys($enF), array_keys($frF))), "Clés manquantes dans {$fichier}");
        }
        // Les sous-clés des règles à variantes (taille, mot de passe) sont aussi traduites.
        foreach (['between', 'gt', 'gte', 'lt', 'lte', 'max', 'min', 'size', 'password'] as $regle) {
            $this->assertSame(array_keys($en[$regle]), array_keys($fr[$regle]), "Variantes de « {$regle} »");
        }
    }

    public function test_aucun_message_de_validation_francais_ne_reste_en_anglais(): void
    {
        $fr = require lang_path('fr/validation.php');
        $messages = [];
        array_walk_recursive($fr, function ($valeur, $cle) use (&$messages) {
            if (is_string($valeur)) {
                $messages[] = $valeur;
            }
        });
        unset($fr);
        foreach ($messages as $message) {
            foreach (self::MOTS_ANGLAIS as $motif) {
                $this->assertDoesNotMatchRegularExpression($motif, $message, "Reste d'anglais : {$message}");
            }
        }
    }

    public function test_cas_d_erreur_typiques_donnent_des_messages_en_francais(): void
    {
        $this->preparerDonneesFinancieres();
        $this->etudiant('T-DOUBLON'); // matricule déjà pris

        $cas = [
            'champ obligatoire' => [['nom' => ''], ['nom' => 'required'], 'nom', 'Le champ nom est obligatoire.'],
            'e-mail invalide' => [['email' => 'pas-un-courriel'], ['email' => 'email'], 'email', 'Le champ adresse e-mail doit être une adresse e-mail valide.'],
            'date invalide' => [['date_naissance' => 'hier'], ['date_naissance' => 'date'], 'date_naissance', 'Le champ date de naissance doit être une date valide.'],
            'nombre invalide' => [['montant' => 'abc'], ['montant' => 'numeric'], 'montant', 'Le champ montant doit être un nombre.'],
            'longueur maximale' => [['postnom' => str_repeat('a', 70)], ['postnom' => 'max:60'], 'postnom', 'Le champ postnom ne doit pas contenir plus de 60 caractères.'],
            'taille de fichier' => [['fichier' => UploadedFile::fake()->create('gros.pdf', 6000, 'application/pdf')], ['fichier' => 'max:5120'], 'fichier', 'Le fichier fichier ne doit pas peser plus de 5120 Ko.'],
            'doublon' => [['matricule' => 'T-DOUBLON'], ['matricule' => 'unique:etudiants,matricule'], 'matricule', 'La valeur de matricule est déjà utilisée.'],
            'valeur inexistante' => [['devise' => 'ZZZ'], ['devise' => 'exists:devises,code'], 'devise', 'La valeur choisie pour devise n\'est pas valide.'],
            'confirmation' => [['password' => 'abc', 'password_confirmation' => 'xyz'], ['password' => 'confirmed'], 'password', 'La confirmation du champ mot de passe ne correspond pas.'],
            'mot de passe sans chiffre' => [['password' => 'seulement-des-lettres'], ['password' => [Password::min(10)->letters()->numbers()]], 'password', 'Le champ mot de passe doit contenir au moins un chiffre.'],
        ];

        foreach ($cas as $nom => [$donnees, $regles, $champ, $attendu]) {
            $validateur = Validator::make($donnees, $regles);
            $this->assertTrue($validateur->fails(), $nom);
            $this->assertSame($attendu, $validateur->errors()->first($champ), $nom);
        }
    }

    public function test_les_messages_d_authentification_et_de_pagination_sont_en_francais(): void
    {
        $this->assertSame('Ces identifiants ne correspondent à aucun compte.', __('auth.failed'));
        $this->assertStringContainsString('secondes', __('auth.throttle', ['seconds' => 30]));
        $this->assertSame('Suivant &raquo;', Lang::get('pagination.next'));
        $this->assertSame('Aucun compte ne correspond à cette adresse e-mail.', __('passwords.user'));
    }

    public function test_formulaire_de_connexion_etudiant_champs_vides_en_francais(): void
    {
        $this->post(route('etudiant.connexion.envoyer'), ['matricule' => '', 'mot_de_passe' => ''])
            ->assertSessionHasErrors(['matricule' => 'Saisissez votre matricule.', 'mot_de_passe' => 'Saisissez votre mot de passe.']);
    }

    public function test_depot_de_recu_erreurs_en_francais_y_compris_les_regles_sans_message_dedie(): void
    {
        $this->preparerDonneesFinancieres();
        $this->avecCompte($this->etudiant);
        $this->seConnecter('T-001');

        $reponse = $this->post(route('etudiant.deposer.envoyer'), [
            'reference' => str_repeat('R', 81), 'montant' => '', 'devise' => '', 'date_recu' => '',
            'fichier' => UploadedFile::fake()->create('gros.pdf', 6000, 'application/pdf'),
        ]);
        $reponse->assertSessionHasErrors(['reference', 'montant', 'devise', 'date_recu', 'fichier']);

        foreach (session('errors')->getBag('default')->all() as $message) {
            foreach (self::MOTS_ANGLAIS as $motif) {
                $this->assertDoesNotMatchRegularExpression($motif, $message, "Message en anglais : {$message}");
            }
        }
        $this->assertSame('Le fichier est trop lourd (5 Mo au plus). Réduisez la taille de la photo et recommencez.', session('errors')->first('fichier'));
    }

    public function test_changement_de_mot_de_passe_etudiant_erreurs_en_francais(): void
    {
        $this->preparerDonneesFinancieres();
        $this->avecCompte($this->etudiant);
        $this->seConnecter('T-001');

        $this->post(route('etudiant.mot-de-passe.changer'), [
            'mot_de_passe_actuel' => self::MOT_DE_PASSE, 'nouveau_mot_de_passe' => 'court1', 'nouveau_mot_de_passe_confirmation' => 'court1',
        ])->assertSessionHasErrors(['nouveau_mot_de_passe' => 'Le nouveau mot de passe doit avoir au moins 10 caractères.']);
    }

    public function test_rapports_d_import_par_ligne_en_francais(): void
    {
        $this->preparerDonneesFinancieres();
        $import = (new ImportEtudiants($this->annee))->traiter([
            ['nom' => '', 'sexe' => 'M'],
            ['nom' => 'NomFictif', 'sexe' => 'X'],
        ]);

        $this->assertSame('Nom manquant.', $import->erreurs[2]);
        $this->assertSame('Sexe invalide (M ou F attendu).', $import->erreurs[3]);
    }
}
