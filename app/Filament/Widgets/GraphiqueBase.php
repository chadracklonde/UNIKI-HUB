<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\LitLeTableauDeBord;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

/**
 * Graphique léger du tableau de bord. Couleurs de l'Université (bleu #0D1C9E ; bleu clair pour la 2e série).
 * Les valeurs sont toujours données aussi en texte (tableau lisible par un lecteur d'écran).
 */
abstract class GraphiqueBase extends ChartWidget
{
    use LitLeTableauDeBord;

    public const BLEU = '#0D1C9E';

    /** Chiffres calculés à chaque affichage ; pas de rafraîchissement automatique (connexion limitée). */
    protected ?string $pollingInterval = null;

    public const BLEU_CLAIR = '#9EA6FF';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    protected ?string $maxHeight = '280px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => count($this->getData()['datasets'] ?? []) > 1]], 'scales' => ['y' => ['beginAtZero' => true]]];
    }

    /** @return array{0: list<string>, 1: array<string, list<string>>} libellés de colonnes, puis lignes [libellé => valeurs formatées] */
    abstract protected function tableauTexte(): array;

    public function getChartAssistiveContent(): string|View|Htmlable|null
    {
        [$colonnes, $lignes] = $this->tableauTexte();

        return view('filament.widgets.valeurs-graphique', ['colonnes' => $colonnes, 'lignes' => $lignes]);
    }
}
