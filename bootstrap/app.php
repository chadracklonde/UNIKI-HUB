<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Un visiteur non connecté qui ouvre l'espace étudiant (ou le fichier d'un reçu) va à la connexion étudiante ;
        // le reste du site passe par la connexion de l'administration.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('etudiant', 'etudiant/*', 'recus/*')
            ? route('etudiant.connexion')
            : '/admin/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
