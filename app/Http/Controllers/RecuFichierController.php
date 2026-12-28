<?php

namespace App\Http\Controllers;

use App\Models\Recu;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sert le fichier d'un reçu depuis le disque privé, aux seules personnes autorisées (connexion obligatoire).
 * Pour un étudiant, un reçu inexistant et le reçu d'un autre étudiant donnent la même réponse (404) : les
 * identifiants ne peuvent pas être énumérés. Le personnel sans droit reçoit 403.
 */
class RecuFichierController extends Controller
{
    public function __invoke(string $recu): StreamedResponse
    {
        $user = auth()->user();
        $modele = ctype_digit($recu) ? Recu::find((int) $recu) : null;
        $estEtudiant = $user?->hasRole('etudiant') ?? false;

        if (! $modele || ! $modele->peutEtreVuPar($user)) {
            abort($estEtudiant || ! $modele ? 404 : 403);
        }
        abort_unless($modele->fichierExiste(), 404);

        return Storage::disk(Recu::DISQUE)->response($modele->fichier, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
