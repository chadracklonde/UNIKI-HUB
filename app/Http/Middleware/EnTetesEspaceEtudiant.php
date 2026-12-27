<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes de sécurité de l'espace étudiant : pas de mise en cache des pages personnelles, pas d'intégration dans un cadre. */
class EnTetesEspaceEtudiant
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        $reponse->headers->set('X-Frame-Options', 'DENY');
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->headers->set('Referrer-Policy', 'same-origin');
        if (! $reponse->headers->has('Content-Security-Policy')) {
            $reponse->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'none'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
        }
        // Une page personnelle ne doit pas rester consultable avec le bouton « retour » d'un téléphone partagé.
        $reponse->headers->set('Cache-Control', 'no-store, private');

        return $reponse;
    }
}
