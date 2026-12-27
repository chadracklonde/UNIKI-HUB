<?php

namespace App\Exports;

use App\Models\Etudiant;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Export Excel du tableau de bord : une feuille par thème, chiffres agrégés uniquement. */
class ExportTableauDeBord implements Export, WithMultipleSheets
{
    /** @param array<string, mixed> $d résultat de TableauDeBord::instantane() */
    public function __construct(private array $d) {}

    public function sheets(): array
    {
        $d = $this->d;
        $devise = $d['devise'];
        $euros = fn (int $c) => round($c / 100, 2);
        $statuts = Etudiant::STATUTS;

        $synthese = [
            ['Université de Kindu – Tableau de bord du Comité', null],
            ['Année académique', $d['annee']?->libelle ?? 'Aucune année'],
            ['Édité le', $d['genere_le']->format('d/m/Y à H:i')],
            ['Étudiants inscrits', $d['etudiants']['total']],
            ['Personnel (total)', $d['personnel']['total']],
            ...array_map(fn ($g) => ['Personnel '.mb_strtolower($g['libelle']), $g['effectif']], $d['personnel']['groupes']),
            ["Attendu ($devise)", $euros($d['recouvrement']['total']['attendu'])],
            ["Perçu ($devise)", $euros($d['recouvrement']['total']['paye'])],
            ["Reste à payer ($devise)", $euros($d['recouvrement']['total']['reste'])],
            ['Taux de recouvrement (%)', $d['recouvrement']['total']['taux']],
        ];
        $nc = $d['recouvrement']['non_comptabilise'];
        $synthese[] = [null, null];
        $synthese[] = ['Non comptabilisé dans le recouvrement', null];
        $synthese[] = ['Paiements en écart', $nc['ecarts']];
        $synthese[] = ["Montant des écarts convertibles ($devise)", $euros($nc['ecarts_montant'])];
        $synthese[] = ['Écarts sans taux de change', $nc['ecarts_sans_taux']];
        $synthese[] = ['Paiements non rapprochés', $nc['non_rapproches']];
        $synthese[] = ['Paiements rapprochés exclus (taux de change manquant)', $nc['sans_taux']];
        $synthese[] = ['Inscriptions dont un frais n\'a pas de taux de change', $nc['frais_sans_taux']];
        $synthese[] = ['Paiements rapprochés d\'étudiants archivés (non comptés)', $nc['etudiants_archives']];

        $groupes = $d['personnel']['groupes'];
        $entetesGroupes = array_map(fn ($g) => $g['libelle'], $groupes);
        $ventiler = fn (array $lignes) => array_map(fn ($l) => [$l['libelle'], ...array_values($l['groupes']), $l['total']], $lignes);

        return [
            new FeuilleTableau('Synthèse', ['Indicateur', 'Valeur'], $synthese),
            new FeuilleTableau('Étudiants par faculté', ['Faculté', 'Sigle', 'Total', ...array_values($statuts)],
                array_map(fn ($f) => [$f['faculte'], $f['sigle'], $f['total'], ...array_map(fn ($s) => $f['statuts'][$s] ?? 0, array_keys($statuts))], $d['etudiants']['facultes'])),
            new FeuilleTableau('Personnel par catégorie', ['Catégorie', 'Effectif'], array_map(fn ($c) => [$c['libelle'], $c['effectif']], $d['personnel']['categories'])),
            new FeuilleTableau('Personnel par service', ['Service', ...$entetesGroupes, 'Total'], $ventiler($d['personnel']['par_service'])),
            new FeuilleTableau('Personnel par faculté', ['Faculté', ...$entetesGroupes, 'Total'], $ventiler($d['personnel']['par_faculte'])),
            new FeuilleTableau('Personnel par statut', ['Statut', ...$entetesGroupes, 'Total'], $ventiler($d['personnel']['par_statut'])),
            new FeuilleTableau('Recouvrement', ['Faculté', 'Inscrits', "Attendu ($devise)", "Perçu ($devise)", "Reste ($devise)", "Excédent ($devise)", 'Taux (%)'],
                array_map(fn ($f) => [$f['faculte'], $f['inscrits'], $euros($f['attendu']), $euros($f['paye']), $euros($f['reste']), $euros($f['excedent']), $f['taux']], $d['recouvrement']['facultes'])),
            new FeuilleTableau('Évolution', ['Année académique', 'Étudiants', "Attendu ($devise)", "Perçu ($devise)", "Reste ($devise)", 'Taux (%)'],
                array_map(fn ($e) => [$e['annee'], $e['etudiants'], $euros($e['attendu']), $euros($e['paye']), $euros($e['reste']), $e['taux']], $d['evolution'])),
        ];
    }
}
