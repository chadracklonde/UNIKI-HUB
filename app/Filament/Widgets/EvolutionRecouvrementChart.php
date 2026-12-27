<?php

namespace App\Filament\Widgets;

use App\Support\Montant;

class EvolutionRecouvrementChart extends GraphiqueBase
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'Évolution du recouvrement';

    protected ?string $description = 'Attendu et perçu, en USD, toutes années académiques.';

    protected function getData(): array
    {
        $e = $this->service()->evolution();

        return [
            'datasets' => [
                ['label' => 'Attendu (USD)', 'data' => array_map(fn ($x) => $x['attendu'] / 100, $e), 'backgroundColor' => self::BLEU_CLAIR, 'borderColor' => self::BLEU, 'borderWidth' => 1, 'borderRadius' => 4],
                ['label' => 'Perçu (USD)', 'data' => array_map(fn ($x) => $x['paye'] / 100, $e), 'backgroundColor' => self::BLEU, 'borderRadius' => 4],
            ],
            'labels' => array_column($e, 'annee'),
        ];
    }

    protected function tableauTexte(): array
    {
        return [['Attendu', 'Perçu', 'Taux'], collect($this->service()->evolution())->mapWithKeys(fn ($x) => [$x['annee'] => [
            Montant::formater($x['attendu']), Montant::formater($x['paye']), $x['taux'] === null ? '—' : $x['taux'].' %',
        ]])->all()];
    }
}
