<?php

namespace App\Filament\Resources\Etudiants\RelationManagers;

use App\Models\Inscription;
use App\Services\SituationFinanciere;
use App\Support\Montant;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;

/** Situation financière par année : tranches payées et reste à payer en USD (lecture seule). */
class SituationFinanciereRelationManager extends RelationManager
{
    protected static string $relationship = 'inscriptions';

    protected static ?string $title = 'Situation financière';

    /** Calculs de la requête en cours (une seule fois par inscription). */
    protected array $calculs = [];

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'scolarite']) ?? false;
    }

    /** @return array<string, mixed> */
    private function situation(Inscription $i): array
    {
        return $this->calculs[$i->id] ??= app(SituationFinanciere::class)->pourInscription($i);
    }

    public function table(Table $table): Table
    {
        $argent = fn (string $cle) => fn (Inscription $i) => Montant::formater($this->situation($i)[$cle]);

        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn ($query) => $query->with(['anneeAcademique', 'auditoire.faculte']))
            ->columns([
                TextColumn::make('anneeAcademique.libelle')->label('Année'),
                TextColumn::make('auditoire.intitule')->label('Auditoire'),
                TextColumn::make('attendu')->label('Attendu')->state($argent('attendu')),
                TextColumn::make('paye')->label('Payé')->state($argent('paye')),
                TextColumn::make('reste')->label('Reste à payer')->state($argent('reste'))->weight('bold')
                    ->color(fn (Inscription $i) => $this->situation($i)['reste'] > 0 ? 'danger' : 'success'),
                TextColumn::make('tranches')->label('Tranches payées')
                    ->state(fn (Inscription $i) => ($s = $this->situation($i))['tranches_payees'].' / '.$s['tranches_total']),
                TextColumn::make('alertes')->label('À vérifier')->wrap()
                    ->state(fn (Inscription $i) => collect($this->situation($i)['alertes'])
                        ->merge(collect($this->situation($i)['ecarts'])->pluck('motif'))->implode(' ') ?: null)
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('detail')->label('Détail')->icon('heroicon-o-list-bullet')
                    ->modalHeading(fn (Inscription $i) => 'Détail '.$i->anneeAcademique->libelle)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
                    ->modalContent(fn (Inscription $i): View => view('filament.situation-detail', ['s' => $this->situation($i)])),
            ]);
    }
}
