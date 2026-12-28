<?php

namespace App\Http\Controllers\Etudiant;

use App\Http\Controllers\Controller;
use App\Http\Requests\DepotRecuRequest;
use App\Models\Devise;
use App\Services\DepotRecu;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepotRecuController extends Controller
{
    public function formulaire(Request $request, DepotRecu $depot): View
    {
        $etudiant = $request->attributes->get('etudiant');

        return view('etudiant.deposer', [
            'optionsFrais' => $depot->optionsFrais($etudiant),
            'devises' => Devise::where('actif', true)->orderByDesc('reference')->orderBy('code')->pluck('code'),
            'tailleMaxMo' => DepotRecu::TAILLE_MAX_KO / 1024,
        ]);
    }

    public function deposer(DepotRecuRequest $requete, DepotRecu $depot): RedirectResponse
    {
        // L'étudiant vient de la session : le formulaire ne peut pas en désigner un autre.
        $etudiant = $requete->attributes->get('etudiant');

        try {
            $depot->deposer($etudiant, $requete->user(), $requete->safe()->except(['photo', 'fichier']), $requete->piece());
        } catch (DomainException $e) {
            return back()->withInput($requete->except(['photo', 'fichier']))->withErrors([$requete->file('photo') ? 'photo' : 'fichier' => $e->getMessage()]);
        }

        return redirect()->route('etudiant.paiements')->with('info', 'Votre reçu a bien été déposé. Il est en attente de vérification par le service de contrôle.');
    }
}
