<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\LitLeTableauDeBord;
use Filament\Widgets\Widget;

/** Les chiffres du tableau de bord sous forme de tableaux (lisibles sur téléphone : défilement horizontal, sans graphique). */
class TableauxWidget extends Widget
{
    use LitLeTableauDeBord;

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.tableaux';

    protected function getViewData(): array
    {
        return ['d' => $this->service()->instantane($this->annee())];
    }
}
