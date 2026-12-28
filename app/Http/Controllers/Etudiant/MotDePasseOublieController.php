<?php

namespace App\Http\Controllers\Etudiant;

use App\Http\Controllers\Controller;
use App\Mail\LienMotDePasseEtudiant;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as RegleMotDePasse;
use Illuminate\View\View;
use Throwable;

/**
 * « Mot de passe oublié » de l'espace étudiant (par e-mail).
 *
 * - Identifiant : le matricule. L'e-mail utilisé est celui de la FICHE de l'étudiant (s'il en a un) ; l'adresse
 *   technique du compte (…@etudiants.uniki-hub.invalid) ne sert à rien.
 * - Réponse TOUJOURS identique (même message, même redirection) : matricule inconnu, fiche sans e-mail, compte désactivé
 *   ou envoi réussi sont indiscernables. Recherche et envoi se font APRÈS l'envoi de la réponse (defer) : la durée
 *   ne dépend pas de l'existence du compte ni de la lenteur du serveur de courrier.
 * - Lien à usage unique, valable 60 minutes, jeton stocké haché (broker « etudiants » de Laravel). Le lien ne contient
 *   que le jeton : pour l'utiliser il faut aussi saisir son matricule.
 * - Limitation des demandes par adresse IP et par matricule (comptées que le matricule existe ou non).
 * - Journal : demande et réinitialisation, jamais le jeton ni un mot de passe.
 */
class MotDePasseOublieController extends Controller
{
    private const MAX_DEMANDES_PAR_IP = 10;        // par 15 minutes, tous matricules confondus
    private const MAX_DEMANDES_PAR_MATRICULE = 3;  // par heure, toutes adresses IP confondues (évite l'envoi en rafale à un étudiant)
    private const MAX_ESSAIS_REINITIALISATION = 5; // échecs par 15 minutes et par IP

    public const MESSAGE_DEMANDE = "Si ce matricule correspond à un compte actif avec une adresse e-mail enregistrée, un lien vient de lui être envoyé (valable 60 minutes). Sans nouvelle dans quelques minutes, contactez la scolarité.";

    private const MESSAGE_LIEN_INVALIDE = "Ce lien n'est plus valable, ou le matricule ne correspond pas. Refaites une demande depuis la page de connexion, ou contactez la scolarité.";

    public function formulaire(): View
    {
        return view('etudiant.mot-de-passe-oublie');
    }

    public function envoyer(Request $request): RedirectResponse
    {
        $donnees = $request->validate(['matricule' => ['required', 'string', 'max:60']], [
            'matricule.required' => 'Saisissez votre matricule.',
            'matricule.max' => 'Saisissez votre matricule.',
        ]);
        $matricule = trim($donnees['matricule']);
        $ip = (string) $request->ip();

        $cleIp = 'oubli-etudiant-ip:'.$ip;
        if (RateLimiter::tooManyAttempts($cleIp, self::MAX_DEMANDES_PAR_IP)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($cleIp) / 60));

            return back()->withInput($request->only('matricule'))->with('erreur', "Trop de demandes. Patientez {$minutes} minute(s) avant de réessayer.");
        }
        RateLimiter::hit($cleIp, 900);

        $cleMatricule = 'oubli-etudiant:'.Str::lower($matricule);
        $limite = RateLimiter::tooManyAttempts($cleMatricule, self::MAX_DEMANDES_PAR_MATRICULE);
        if (! $limite) {
            RateLimiter::hit($cleMatricule, 3600);
            // Après la réponse : le visiteur n'attend ni la recherche ni le serveur de courrier.
            defer(fn () => $this->traiterLaDemande($matricule, $ip));
        }

        return redirect()->route('etudiant.oublie')->with('info', self::MESSAGE_DEMANDE);
    }

    public function formulaireReinitialisation(string $token): View
    {
        return view('etudiant.reinitialiser', ['token' => $token]);
    }

    public function reinitialiser(Request $request, string $token): RedirectResponse
    {
        $ip = (string) $request->ip();
        $cle = 'reinit-etudiant-ip:'.$ip;
        if (RateLimiter::tooManyAttempts($cle, self::MAX_ESSAIS_REINITIALISATION)) {
            return back()->with('erreur', 'Trop de tentatives. Patientez quelques minutes avant de réessayer.');
        }

        $donnees = $request->validate([
            'matricule' => ['required', 'string', 'max:60'],
            'nouveau_mot_de_passe' => ['required', 'string', 'max:200', 'confirmed', RegleMotDePasse::min(10)->letters()->numbers()],
        ], [
            'matricule.required' => 'Saisissez votre matricule.',
            'nouveau_mot_de_passe.required' => 'Choisissez un nouveau mot de passe.',
            'nouveau_mot_de_passe.confirmed' => 'La confirmation ne correspond pas au nouveau mot de passe.',
            'nouveau_mot_de_passe.min' => 'Le nouveau mot de passe doit avoir au moins 10 caractères.',
            'nouveau_mot_de_passe.letters' => 'Le nouveau mot de passe doit contenir au moins une lettre.',
            'nouveau_mot_de_passe.numbers' => 'Le nouveau mot de passe doit contenir au moins un chiffre.',
        ]);
        $matricule = trim($donnees['matricule']);

        $fiche = $this->fiche($matricule);
        $user = $this->compteActif($fiche);
        $courtier = Password::broker('etudiants');
        $echec = fn () => back()->withInput($request->only('matricule'))->with('erreur', self::MESSAGE_LIEN_INVALIDE);

        // Matricule inconnu, compte désactivé, jeton faux ou expiré : une seule et même réponse.
        if (! $user || ! $courtier->getRepository()->exists($user, $token)) {
            RateLimiter::hit($cle, 900);

            return $echec();
        }
        if (mb_strtolower($donnees['nouveau_mot_de_passe']) === mb_strtolower($fiche->matricule)) {
            return back()->withErrors(['nouveau_mot_de_passe' => 'Le mot de passe ne peut pas être votre matricule.']);
        }

        $statut = $courtier->reset(
            ['email' => $user->email, 'token' => $token, 'password' => $donnees['nouveau_mot_de_passe']],
            function (User $u, string $motDePasse) {
                $u->forceFill(['password' => $motDePasse, 'doit_changer_mot_de_passe' => false, 'remember_token' => Str::random(60)])->save();
            }
        );

        if ($statut !== Password::PASSWORD_RESET) {
            RateLimiter::hit($cle, 900);
            activity('espace_etudiant')->causedBy($user)->withProperties(['ip' => $ip])->log('Réinitialisation du mot de passe refusée (lien invalide ou expiré)');

            return $echec();
        }

        RateLimiter::clear($cle);
        activity('espace_etudiant')->causedBy($user)->performedOn($user)->withProperties(['ip' => $ip])->log('Mot de passe réinitialisé par e-mail');

        return redirect()->route('etudiant.connexion')->with('info', 'Votre mot de passe a été changé. Vous pouvez vous connecter.');
    }

    /** Hors réponse HTTP : jamais d'erreur visible pour le visiteur. Aucun jeton ni mot de passe dans le journal. */
    private function traiterLaDemande(string $matricule, string $ip): void
    {
        try {
            $fiche = $this->fiche($matricule);
            $user = $this->compteActif($fiche);
            $email = $fiche?->email ? trim($fiche->email) : null;

            if (! $user || ! $fiche || ! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if ($user) {
                    activity('espace_etudiant')->causedBy($user)->withProperties(['ip' => $ip])->log('Demande de réinitialisation du mot de passe sans suite (aucune adresse e-mail valide sur la fiche)');
                }
                // Même travail de hachage que pour un vrai jeton : si le serveur n'envoie pas la réponse avant de
                // terminer (pas de FastCGI), la durée ne distingue pas ces cas d'un envoi (hors latence du courrier).
                Hash::make(Str::random(40));

                return;
            }

            Password::broker('etudiants')->sendResetLink(['email' => $user->email], function (User $u, string $token) use ($email) {
                $lien = route('etudiant.reinitialisation', ['token' => $token]);
                Mail::to($email)->send(new LienMotDePasseEtudiant($lien));
            });
            activity('espace_etudiant')->causedBy($user)->withProperties(['ip' => $ip])->log('Demande de réinitialisation du mot de passe par e-mail');
        } catch (Throwable $e) {
            // Le message d'erreur peut citer le serveur de courrier, jamais le jeton ni le lien.
            report(new \RuntimeException('Envoi du lien de mot de passe oublié impossible : '.class_basename($e)));
        }
    }

    private function fiche(string $matricule): ?Etudiant
    {
        $fiches = Etudiant::whereRaw('LOWER(matricule) = ?', [mb_strtolower($matricule)])->whereNotNull('user_id')->get();

        return $fiches->count() === 1 ? $fiches->first() : null;
    }

    /** Compte du rôle étudiant, actif, rattaché à une fiche non archivée. */
    private function compteActif(?Etudiant $fiche): ?User
    {
        $user = $fiche?->user_id ? User::find($fiche->user_id) : null;

        return $user && $user->actif && $user->hasRole('etudiant') ? $user : null;
    }
}
