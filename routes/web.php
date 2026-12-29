<?php

use App\Http\Controllers\Etudiant\ConnexionController;
use App\Http\Controllers\Etudiant\DepotRecuController;
use App\Http\Controllers\Etudiant\EspaceController;
use App\Http\Controllers\Etudiant\MotDePasseController;
use App\Http\Controllers\Etudiant\MotDePasseOublieController;
use App\Http\Controllers\Etudiant\RecuOfficielController;
use Illuminate\Support\Facades\Route;

// Page d'accueil : deux entrées, l'espace étudiant et l'administration.
Route::view('/', 'accueil')->name('accueil');

// Fichier d'un reçu : connexion obligatoire, puis contrôle d'accès dans le contrôleur.
Route::get('/recus/{recu}/fichier', \App\Http\Controllers\RecuFichierController::class)->middleware('auth')->name('recus.fichier');

// Espace étudiant (M4) : pages Blade légères, sans Filament, sans JavaScript.
Route::prefix('etudiant')->name('etudiant.')->middleware(\App\Http\Middleware\EnTetesEspaceEtudiant::class)->group(function () {
    Route::get('connexion', [ConnexionController::class, 'afficher'])->name('connexion');
    Route::post('connexion', [ConnexionController::class, 'connecter'])->name('connexion.envoyer');

    // Mot de passe oublié (par e-mail) : sans connexion ; limitation des demandes dans le contrôleur.
    Route::get('mot-de-passe-oublie', [MotDePasseOublieController::class, 'formulaire'])->name('oublie');
    Route::post('mot-de-passe-oublie', [MotDePasseOublieController::class, 'envoyer'])->name('oublie.envoyer');
    Route::get('mot-de-passe/reinitialiser/{token}', [MotDePasseOublieController::class, 'formulaireReinitialisation'])->where('token', '[A-Za-z0-9]{40,100}')->name('reinitialisation');
    Route::post('mot-de-passe/reinitialiser/{token}', [MotDePasseOublieController::class, 'reinitialiser'])->where('token', '[A-Za-z0-9]{40,100}')->name('reinitialisation.envoyer');

    // La déconnexion reste possible pour tout compte connecté (même désactivé ou non rattaché à une fiche).
    Route::post('deconnexion', [ConnexionController::class, 'deconnecter'])->middleware('auth')->name('deconnexion');

    Route::middleware(['auth', \Illuminate\Session\Middleware\AuthenticateSession::class, \App\Http\Middleware\EspaceEtudiant::class])->group(function () {
        Route::get('/', [EspaceController::class, 'accueil'])->name('accueil');
        Route::get('situation', [EspaceController::class, 'situation'])->name('situation');
        Route::get('paiements', [EspaceController::class, 'paiements'])->name('paiements');
        Route::get('paiements/{paiement}/recu-officiel', RecuOfficielController::class)->name('recu-officiel');
        Route::get('recus/deposer', [DepotRecuController::class, 'formulaire'])->name('deposer');
        Route::post('recus/deposer', [DepotRecuController::class, 'deposer'])->middleware('throttle:12,60')->name('deposer.envoyer');
        Route::get('mot-de-passe', [MotDePasseController::class, 'formulaire'])->name('mot-de-passe');
        Route::post('mot-de-passe', [MotDePasseController::class, 'changer'])->name('mot-de-passe.changer');
    });
});
