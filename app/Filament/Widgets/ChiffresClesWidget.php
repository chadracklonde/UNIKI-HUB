<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\LitLeTableauDeBord;
use App\Support\Montant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ChiffresClesWidget extends StatsOverviewWidget
{
    use LitLeTableauDeBord;

    protected static ?int $sort = 1;

    /** Chiffres calculés à chaque affichage ; pas de rafraîchissement automatique (connexion limitée). */
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $annee = $this->annee();
        $etudiants = $this->service()->effectifsEtudiants($annee);
        $personnel = $this->service()->effectifsPersonnel();
        $t = $this->service()->recouvrement($annee, false)['total'];
        $devise = Montant::deviseReference();
        $periode = $annee ? "Année {$annee->libelle}" : 'Aucune année académique';

        $stats = [Stat::make('Étudiants inscrits', number_format($etudiants['total'], 0, ',', ' '))->description($periode)->color('primary')];
        foreach ($personnel['groupes'] as $g) {
            $stats[] = Stat::make('Personnel '.mb_strtolower($g['libelle']), number_format($g['effectif'], 0, ',', ' '))->description('Fiches actives')->color('primary');
        }

        return [
            ...$stats,
            Stat::make('Attendu', Montant::formater($t['attendu'], $devise))->description($periode),
            Stat::make('Perçu', Montant::formater($t['paye'], $devise))->description('Paiements rapprochés'),
            Stat::make('Reste à payer', Montant::formater($t['reste'], $devise))->description('Hors excédents'),
            Stat::make('Taux de recouvrement', $t['taux'] === null ? '—' : number_format($t['taux'], 1, ',', ' ').' %')->description('Part de l\'attendu couverte')->color('primary'),
        ];
    }
}
