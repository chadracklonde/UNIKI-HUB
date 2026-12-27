<?php

namespace App\Http\Controllers\Etudiant;

use App\Http\Controllers\Controller;
use App\Models\Paiement;
use App\Services\SituationFinanciere;
use App\Support\Montant;
use App\Support\NumeroRecu;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pages de consultation (F4.2). Tout part de l'étudiant lié à la session (posé par le middleware) :
 * aucune de ces routes ne prend d'identifiant d'étudiant, de paiement ou de reçu.
 */
class EspaceController extends Controller
{
    public function __construct(private SituationFinanciere $situation) {}

    /** Fiche : identité (lecture seule), inscription actuelle et historique. */
    public function accueil(Request $request): View
    {
        $etudiant = $request->attributes->get('etudiant');
        $inscriptions = $etudiant->inscriptions()->with(['anneeAcademique', 'auditoire.faculte', 'auditoire.departement'])->get();

        return view('etudiant.accueil', [
            'etudiant' => $etudiant,
            'actuelle' => $inscriptions->first(),
            'inscriptions' => $inscriptions,
            'statuts' => \App\Models\Etudiant::STATUTS,
        ]);
    }

    /** Situation financière par année, calculée par SituationFinanciere (seule source des montants). */
    public function situation(Request $request): View
    {
        $etudiant = $request->attributes->get('etudiant');
        $annees = $this->situation->pourEtudiant($etudiant)->map(function (array $s) {
            $s['messages'] = $this->messagesClairs($s);

            return $s;
        });

        return view('etudiant.situation', ['etudiant' => $etudiant, 'annees' => $annees, 'devise' => Montant::deviseReference()]);
    }

    /** Paiements rapprochés (avec reçu officiel) et reçus déposés (avec leur statut). */
    public function paiements(Request $request): View
    {
        $etudiant = $request->attributes->get('etudiant');

        $paiements = $etudiant->paiements()->comptabilises()->with('anneeAcademique')->get()->map(function (Paiement $p) {
            $usd = $p->devise === Montant::deviseReference() ? null : $this->situation->enReference($p->montant, $p->devise, $p->date_paiement);

            return ['paiement' => $p, 'numero' => NumeroRecu::pour($p), 'usd' => $usd];
        });

        $recus = $etudiant->recus()->with(['tranche.frais', 'fraisConnexe'])->orderByDesc('id')->get();

        return view('etudiant.paiements', [
            'etudiant' => $etudiant,
            'paiements' => $paiements,
            'recus' => $recus,
            'statuts' => \App\Models\Recu::STATUTS,
            'devise' => Montant::deviseReference(),
        ]);
    }

    /**
     * Les alertes techniques du service, en langage clair, sans montant interne ni nom de réglage.
     *
     * @return list<string>
     */
    private function messagesClairs(array $s): array
    {
        $messages = [];
        if ($s['incomplet']) {
            $messages[] = "Un frais de cette année est exprimé dans une autre devise et n'a pas encore pu être converti en {$s['devise']} (taux de change non enregistré). Le total attendu affiché peut être incomplet : la scolarité complétera la situation.";
        }
        foreach ($s['ecarts'] as $e) {
            $p = $e['paiement'];
            $messages[] = 'Votre paiement du '.$p->date_paiement->format('d/m/Y').' ('.number_format((float) $p->montant, 2, ',', ' ')." {$p->devise}) n'est pas encore compté dans le total payé : le taux de change de cette date n'est pas enregistré. Il le sera dès que la scolarité l'aura saisi.";
        }

        return $messages;
    }
}
