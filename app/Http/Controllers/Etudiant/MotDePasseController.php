<?php

namespace App\Http\Controllers\Etudiant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Changement du mot de passe (obligatoire à la première connexion, ou après une réinitialisation). */
class MotDePasseController extends Controller
{
    public function formulaire(Request $request): View
    {
        return view('etudiant.mot-de-passe', ['obligatoire' => (bool) $request->user()->doit_changer_mot_de_passe]);
    }

    public function changer(Request $request): RedirectResponse
    {
        $user = $request->user();
        $etudiant = $request->attributes->get('etudiant');
        $cle = 'mot-de-passe-etudiant:'.$user->id;

        if (RateLimiter::tooManyAttempts($cle, 5)) {
            return back()->with('erreur', 'Trop de tentatives. Patientez quelques minutes avant de réessayer.');
        }

        $donnees = $request->validate([
            'mot_de_passe_actuel' => ['required', 'string', 'max:200'],
            'nouveau_mot_de_passe' => ['required', 'string', 'max:200', 'confirmed', Password::min(10)->letters()->numbers()],
        ], [
            'mot_de_passe_actuel.required' => 'Saisissez votre mot de passe actuel.',
            'nouveau_mot_de_passe.required' => 'Choisissez un nouveau mot de passe.',
            'nouveau_mot_de_passe.confirmed' => 'La confirmation ne correspond pas au nouveau mot de passe.',
            'nouveau_mot_de_passe.min' => 'Le nouveau mot de passe doit avoir au moins 10 caractères.',
            'nouveau_mot_de_passe.letters' => 'Le nouveau mot de passe doit contenir au moins une lettre.',
            'nouveau_mot_de_passe.numbers' => 'Le nouveau mot de passe doit contenir au moins un chiffre.',
        ]);

        if (! Hash::check($donnees['mot_de_passe_actuel'], $user->password)) {
            RateLimiter::hit($cle, 900);

            return back()->withErrors(['mot_de_passe_actuel' => 'Le mot de passe actuel est incorrect.']);
        }
        if (hash_equals($donnees['mot_de_passe_actuel'], $donnees['nouveau_mot_de_passe'])) {
            return back()->withErrors(['nouveau_mot_de_passe' => "Choisissez un mot de passe différent de l'actuel."]);
        }
        if (mb_strtolower($donnees['nouveau_mot_de_passe']) === mb_strtolower($etudiant->matricule)) {
            return back()->withErrors(['nouveau_mot_de_passe' => 'Le mot de passe ne peut pas être votre matricule.']);
        }

        $user->forceFill(['password' => $donnees['nouveau_mot_de_passe'], 'doit_changer_mot_de_passe' => false])->save();
        RateLimiter::clear($cle);
        Auth::logoutOtherDevices($donnees['nouveau_mot_de_passe']); // les autres appareils connectés doivent se reconnecter
        $request->session()->regenerate();
        activity('espace_etudiant')->causedBy($user)->performedOn($user)->withProperties(['ip' => $request->ip()])->log('Changement de mot de passe');

        return redirect()->route('etudiant.accueil')->with('info', 'Votre mot de passe a été changé.');
    }
}
