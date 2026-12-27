<?php

namespace App\Http\Middleware;

use App\Models\Etudiant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde de l'espace étudiant : rôle `etudiant`, compte actif ET fiche étudiante liée à l'utilisateur connecté.
 * La fiche est déduite de la session (users.id → etudiants.user_id), jamais d'un identifiant reçu dans l'URL
 * ou dans un formulaire : c'est ce qui garantit « un étudiant ne voit que ses données ».
 */
class EspaceEtudiant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->actif) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('etudiant.connexion')->with('erreur', 'Ce compte est désactivé. Contactez la scolarité.');
        }

        if (! $user->hasRole('etudiant')) {
            return response()->view('etudiant.refuse', [], 403);
        }

        $etudiant = Etudiant::where('user_id', $user->id)->first(); // les fiches archivées sont exclues
        if (! $etudiant) {
            return response()->view('etudiant.non-rattache', [], 403);
        }
        $request->attributes->set('etudiant', $etudiant);

        // Mot de passe temporaire : rien d'autre n'est accessible avant de l'avoir changé.
        if ($user->doit_changer_mot_de_passe && ! $request->routeIs('etudiant.mot-de-passe', 'etudiant.mot-de-passe.changer')) {
            return redirect()->route('etudiant.mot-de-passe');
        }

        return $next($request);
    }
}
