<?php

namespace App\Http\Controllers\Etudiant;

use App\Http\Controllers\Controller;
use App\Models\Inscription;
use App\Services\SituationFinanciere;
use App\Support\Montant;
use App\Support\NumeroRecu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Reçu officiel PDF (F4.4) d'un paiement RAPPROCHÉ et non annulé de l'étudiant connecté.
 * Le paiement est cherché parmi les seuls paiements de cet étudiant : l'identifiant d'un autre étudiant, d'un
 * paiement en écart ou annulé, ou inexistant donne la même réponse 404.
 */
class RecuOfficielController extends Controller
{
    public function __invoke(Request $request, string $paiement, SituationFinanciere $situation): Response
    {
        $etudiant = $request->attributes->get('etudiant');
        abort_unless(ctype_digit($paiement), 404);

        $p = $etudiant->paiements()->comptabilises()->with('anneeAcademique')->find((int) $paiement);
        abort_unless($p, 404);

        $inscription = Inscription::with(['auditoire.faculte', 'auditoire.departement'])
            ->where('etudiant_id', $etudiant->id)->where('annee_academique_id', $p->annee_academique_id)->first();
        $reference = Montant::deviseReference();
        $usd = $p->devise === $reference ? null : $situation->enReference($p->montant, $p->devise, $p->date_paiement);

        $numero = NumeroRecu::pour($p);
        activity('espace_etudiant')->causedBy($request->user())->performedOn($p)->log('Téléchargement du reçu officiel '.$numero);

        $pdf = Pdf::loadView('etudiant.recu-officiel', [
            'etudiant' => $etudiant,
            'paiement' => $p,
            'inscription' => $inscription,
            'numero' => $numero,
            'usd' => $usd,
            'reference' => $reference,
            'logo' => self::logo(),
        ])->setPaper('a5', 'portrait');

        return $pdf->download('recu-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $numero).'.pdf');
    }

    private static function logo(): ?string
    {
        $chemin = public_path('images/logo-universite-de-kindu-192x192.webp');

        return is_file($chemin) ? 'data:image/webp;base64,'.base64_encode(file_get_contents($chemin)) : null;
    }
}
