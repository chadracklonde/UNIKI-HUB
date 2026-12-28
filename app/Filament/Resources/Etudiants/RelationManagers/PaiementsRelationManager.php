<?php

namespace App\Filament\Resources\Etudiants\RelationManagers;

use App\Models\Paiement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Paiements de l'étudiant (lecture seule). */
class PaiementsRelationManager extends RelationManager
{
    protected static string $relationship = 'paiements';

    protected static ?string $title = 'Paiements';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'scolarite']) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('date_paiement')->label('Date')->date('d/m/Y'),
                TextColumn::make('montant')->label('Montant')->numeric(2, ',', ' '),
                TextColumn::make('devise')->label('Devise'),
                TextColumn::make('anneeAcademique.libelle')->label('Année')->placeholder('—'),
                TextColumn::make('reference_banque')->label('Réf. banque')->placeholder('—'),
                TextColumn::make('statut_rapprochement')->label('Statut')->badge()
                    ->formatStateUsing(fn (Paiement $p) => $p->estAnnule() ? 'Annulé' : (Paiement::STATUTS[$p->statut_rapprochement] ?? $p->statut_rapprochement))
                    ->color(fn (Paiement $p) => $p->estAnnule() ? 'gray' : match ($p->statut_rapprochement) {
                        'rapproche' => 'success', 'ecart' => 'danger', default => 'warning',
                    }),
            ]);
    }
}
