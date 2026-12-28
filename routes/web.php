<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/recus/{recu}/fichier', \App\Http\Controllers\RecuFichierController::class)->name('recus.fichier');
