<?php

namespace App\Filament\Widgets;

class EtudiantsParFaculteChart extends GraphiqueBase
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Étudiants par faculté';

    protected ?string $description = 'Inscrits de l\'année choisie. Valeurs détaillées dans les tableaux ci-dessous.';

    private function facultes(): array
    {
        return $this->service()->effectifsEtudiants($this->annee())['facultes'];
    }

    protected function getData(): array
    {
        $f = $this->facultes();

        return [
            'datasets' => [['label' => 'Étudiants', 'data' => array_column($f, 'total'), 'backgroundColor' => self::BLEU, 'borderRadius' => 4]],
            'labels' => array_map(fn ($x) => $x['sigle'] ?: $x['faculte'], $f),
        ];
    }

    protected function tableauTexte(): array
    {
        return [['Étudiants'], collect($this->facultes())->mapWithKeys(fn ($x) => [$x['faculte'] => [(string) $x['total']]])->all()];
    }
}
