<?php

namespace App\Filament\Widgets;

class EvolutionEtudiantsChart extends GraphiqueBase
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Évolution des effectifs étudiants';

    protected ?string $description = 'Étudiants inscrits, toutes années académiques.';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $e = $this->service()->evolution();

        return [
            'datasets' => [['label' => 'Étudiants', 'data' => array_column($e, 'etudiants'), 'borderColor' => self::BLEU, 'backgroundColor' => self::BLEU, 'borderWidth' => 2, 'pointRadius' => 4]],
            'labels' => array_column($e, 'annee'),
        ];
    }

    protected function tableauTexte(): array
    {
        return [['Étudiants'], collect($this->service()->evolution())->mapWithKeys(fn ($x) => [$x['annee'] => [(string) $x['etudiants']]])->all()];
    }
}
