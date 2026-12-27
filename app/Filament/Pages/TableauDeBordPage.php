<?php

namespace App\Filament\Pages;

use App\Exports\ExportTableauDeBord;
use App\Filament\Widgets\ChiffresClesWidget;
use App\Filament\Widgets\EtudiantsParFaculteChart;
use App\Filament\Widgets\EvolutionEtudiantsChart;
use App\Filament\Widgets\EvolutionRecouvrementChart;
use App\Filament\Widgets\RecouvrementParFaculteChart;
use App\Filament\Widgets\TableauxWidget;
use App\Models\AnneeAcademique;
use App\Services\TableauDeBord;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\Support\Htmlable;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Page d'accueil du panneau. Comité et super administrateur y trouvent le tableau de bord (M5, chiffres agrégés) et
 * ses exports ; les autres rôles du panneau n'ont que la carte de leur compte.
 */
class TableauDeBordPage extends Dashboard
{
    use HasFiltersForm;

    protected static ?string $slug = 'tableau-de-bord';

    public static function peut(): bool
    {
        return auth()->user()?->peutVoirLeTableauDeBord() ?? false;
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return self::peut() ? 'Tableau de bord' : 'Accueil';
    }

    public function getTitle(): string|Htmlable
    {
        return self::peut() ? 'Tableau de bord du Comité' : 'Accueil';
    }

    public function filtersForm(Schema $schema): Schema
    {
        $service = app(TableauDeBord::class);

        return $schema->components([
            Select::make('annee')
                ->label('Année académique')
                ->options(fn () => $service->annees()->pluck('libelle', 'id'))
                ->default(fn () => $service->anneeParDefaut()?->id)
                ->selectablePlaceholder(false)
                ->live(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            ...(self::peut() ? [$this->getFiltersFormContentComponent()] : []),
            $this->getWidgetsContentComponent(),
        ]);
    }

    public function getWidgets(): array
    {
        if (! self::peut()) {
            return [AccountWidget::class];
        }

        return [
            ChiffresClesWidget::class,
            EtudiantsParFaculteChart::class,
            RecouvrementParFaculteChart::class,
            EvolutionEtudiantsChart::class,
            EvolutionRecouvrementChart::class,
            TableauxWidget::class,
        ];
    }

    private function anneeChoisie(): ?AnneeAcademique
    {
        $id = $this->filters['annee'] ?? null;

        return ($id ? AnneeAcademique::find($id) : null) ?? app(TableauDeBord::class)->anneeParDefaut();
    }

    protected function getHeaderActions(): array
    {
        if (! self::peut()) {
            return [];
        }

        return [
            Action::make('exporter_excel')
                ->label('Exporter (Excel)')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->action(function () {
                    abort_unless(self::peut(), 403);
                    $annee = $this->anneeChoisie();
                    $d = app(TableauDeBord::class)->instantane($annee);

                    return Excel::download(new ExportTableauDeBord($d), $this->nomFichier($annee, 'xlsx'));
                }),
            Action::make('exporter_pdf')
                ->label('Exporter (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->action(function () {
                    abort_unless(self::peut(), 403);
                    $annee = $this->anneeChoisie();
                    $pdf = Pdf::loadView('exports.tableau-de-bord', ['d' => app(TableauDeBord::class)->instantane($annee)])->setPaper('a4');

                    return response()->streamDownload(fn () => print ($pdf->output()), $this->nomFichier($annee, 'pdf'));
                }),
        ];
    }

    private function nomFichier(?AnneeAcademique $annee, string $extension): string
    {
        $libelle = $annee ? preg_replace('/[^A-Za-z0-9-]+/', '-', $annee->libelle) : 'sans-annee';

        return 'tableau-de-bord-'.$libelle.'-'.now()->format('Y-m-d').'.'.$extension;
    }
}
