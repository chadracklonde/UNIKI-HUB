<?php

namespace App\Filament\Widgets;

use App\Support\Montant;

class RecouvrementParFaculteChart extends GraphiqueBase
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Recouvrement par faculté';

    protected ?string $description = 'Attendu et perçu, en USD, pour l\'année choisie. Valeurs détaillées dans les tableaux ci-dessous.';

    private function facultes(): array
    {
        return $this->service()->recouvrement($this->annee(), false)['facultes'];
    }

    protected function getData(): array
    {
        $f = $this->facultes();

        return [
            'datasets' => [
                ['label' => 'Attendu (USD)', 'data' => array_map(fn ($x) => $x['attendu'] / 100, $f), 'backgroundColor' => self::BLEU_CLAIR, 'borderColor' => self::BLEU, 'borderWidth' => 1, 'borderRadius' => 4],
                ['label' => 'Perçu (USD)', 'data' => array_map(fn ($x) => $x['paye'] / 100, $f), 'backgroundColor' => self::BLEU, 'borderRadius' => 4],
            ],
            'labels' => array_map(fn ($x) => $x['sigle'] ?: $x['faculte'], $f),
        ];
    }

    protected function tableauTexte(): array
    {
        return [['Attendu', 'Perçu', 'Taux'], collect($this->facultes())->mapWithKeys(fn ($x) => [$x['faculte'] => [
            Montant::formater($x['attendu']), Montant::formater($x['paye']), $x['taux'] === null ? '—' : $x['taux'].' %',
        ]])->all()];
    }
}
