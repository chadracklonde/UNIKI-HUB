<?php

namespace App\Http\Controllers;

use App\Models\Recu;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sert le fichier d'un reçu depuis le disque privé, aux seules personnes autorisées. */
class RecuFichierController extends Controller
{
    public function __invoke(Recu $recu): StreamedResponse
    {
        abort_unless($recu->peutEtreVuPar(auth()->user()), 403);
        abort_unless($recu->fichierExiste(), 404);

        return Storage::disk(Recu::DISQUE)->response($recu->fichier, null, ['Cache-Control' => 'private, no-store']);
    }
}
