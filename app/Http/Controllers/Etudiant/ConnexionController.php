<?php

namespace App\Http\Controllers\Etudiant;

use App\Http\Controllers\Controller;
use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Connexion de l'espace étudiant : matricule + mot de passe (voir docs/espace-etudiant.md pour ce choix).
 *
 * - Tous les échecs (matricule inconnu, mauvais mot de passe, fiche sans compte, compte étranger à l'espace
 *   étudiant) donnent le MÊME message et prennent le même temps : on ne peut pas deviner quels matricules existent.
 * - Limitation des tentatives par matricule saisi + adresse IP, et par adresse IP seule.
 * - Pas de « se souvenir de moi » : les téléphones sont souvent partagés.
 */
class ConnexionController extends Controller
{
    private const MAX_PAR_IDENTIFIANT = 5;   // tentatives par matricule saisi + IP
    private const MAX_PAR_IP = 20;           // tentatives par IP, tous matricules confondus
    private const FENETRE_SECONDES = 900;    // 15 minutes

    private const MESSAGE_ECHEC = 'Matricule ou mot de passe incorrect.';

    public function afficher(Request $request): View|RedirectResponse
    {
        if ($request->user()?->hasRole('etudiant')) {
            return redirect()->route('etudiant.accueil');
        }

        return view('etudiant.connexion');
    }

    public function connecter(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'matricule' => ['required', 'string', 'max:60'],
            'mot_de_passe' => ['required', 'string', 'max:200'],
        ], [
            'matricule.required' => 'Saisissez votre matricule.',
            'mot_de_passe.required' => 'Saisissez votre mot de passe.',
            'matricule.max' => self::MESSAGE_ECHEC,
            'mot_de_passe.max' => self::MESSAGE_ECHEC,
        ]);

        $matricule = trim($donnees['matricule']);
        $cleId = 'connexion-etudiant:'.Str::lower($matricule).'|'.$request->ip();
        $cleIp = 'connexion-etudiant-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($cleId, self::MAX_PAR_IDENTIFIANT) || RateLimiter::tooManyAttempts($cleIp, self::MAX_PAR_IP)) {
            $attente = max(RateLimiter::availableIn($cleId), RateLimiter::availableIn($cleIp));
            activity('espace_etudiant')->withProperties(['ip' => $request->ip()])->log('Connexion bloquée : trop de tentatives');

            return back()->withInput($request->only('matricule'))
                ->with('erreur', 'Trop de tentatives. Patientez '.max(1, (int) ceil($attente / 60)).' minute(s) avant de réessayer.');
        }

        $user = $this->trouverCompte($matricule);
        // Toujours une vérification de hachage, même sans compte : même durée dans tous les cas.
        $motDePasseOk = Hash::check($donnees['mot_de_passe'], $user?->password ?? self::empreinteFactice());

        if (! $user || ! $motDePasseOk) {
            RateLimiter::hit($cleId, self::FENETRE_SECONDES);
            RateLimiter::hit($cleIp, self::FENETRE_SECONDES);
            if ($user) {
                activity('espace_etudiant')->causedBy($user)->withProperties(['ip' => $request->ip()])->log('Échec de connexion (mot de passe incorrect)');
            }

            return back()->withInput($request->only('matricule'))->with('erreur', self::MESSAGE_ECHEC);
        }

        // Le mot de passe est correct : on peut, sans rien révéler à un tiers, dire que le compte est désactivé.
        if (! $user->actif) {
            activity('espace_etudiant')->causedBy($user)->withProperties(['ip' => $request->ip()])->log('Connexion refusée (compte désactivé)');

            return back()->withInput($request->only('matricule'))->with('erreur', 'Ce compte est désactivé. Contactez la scolarité.');
        }

        RateLimiter::clear($cleId);
        Auth::login($user); // sans « se souvenir de moi »
        $request->session()->regenerate();
        activity('espace_etudiant')->causedBy($user)->withProperties(['ip' => $request->ip()])->log('Connexion');

        return redirect()->intended(route('etudiant.accueil'));
    }

    public function deconnecter(Request $request): RedirectResponse
    {
        if ($user = $request->user()) {
            activity('espace_etudiant')->causedBy($user)->log('Déconnexion');
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('etudiant.connexion')->with('info', 'Vous êtes déconnecté.');
    }

    /** Le compte d'un étudiant (fiche non archivée) par son matricule ; seul un compte du rôle étudiant est accepté. */
    private function trouverCompte(string $matricule): ?User
    {
        $fiches = Etudiant::whereRaw('LOWER(matricule) = ?', [mb_strtolower($matricule)])->whereNotNull('user_id')->get();
        if ($fiches->count() !== 1) {
            return null;
        }
        $user = User::find($fiches->first()->user_id);

        return $user && $user->hasRole('etudiant') ? $user : null;
    }

    /** Empreinte bcrypt fixe, sans valeur secrète : sert uniquement à égaliser les temps de réponse. */
    private static function empreinteFactice(): string
    {
        return static::$factice ??= Hash::make(Str::random(32));
    }

    private static ?string $factice = null;
}
