<?php

namespace App\Filament\Resources\Etudiants\RelationManagers;

use App\Filament\Support\ChoixAuditoire;
use App\Models\AnneeAcademique;
use App\Models\Etudiant;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Historique du parcours : une inscription par année académique. */
class InscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'inscriptions';

    protected static ?string $title = 'Inscriptions (parcours)';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('annee_academique_id')
                ->label('Année académique')
                ->options(fn () => AnneeAcademique::orderByDesc('debut')->pluck('libelle', 'id'))
                ->default(fn () => AnneeAcademique::where('en_cours', true)->value('id'))
                ->required()
                ->unique(
                    table: 'inscriptions',
                    column: 'annee_academique_id',
                    ignoreRecord: true,
                    modifyRuleUsing: fn ($rule) => $rule->where('etudiant_id', $this->getOwnerRecord()->getKey()),
                    ),
            ...ChoixAuditoire::champs(),
            Select::make('statut')->label('Statut')->options(Etudiant::STATUTS)->default('inscrit')->required(),
            DatePicker::make('date_inscription')->label("Date d'inscription")->default(now()),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('anneeAcademique.libelle')->label('Année')->sortable(),
                TextColumn::make('auditoire.faculte.nom')->label('Faculté'),
                TextColumn::make('auditoire.departement.nom')->label('Département')->placeholder('—'),
                TextColumn::make('auditoire.intitule')->label('Auditoire'),
                TextColumn::make('statut')->label('Statut')->badge()->formatStateUsing(fn ($state) => Etudiant::STATUTS[$state] ?? $state),
                TextColumn::make('date_inscription')->label('Date')->date('d/m/Y'),
            ])
            ->headerActions([CreateAction::make()->label('Ajouter une inscription')])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }
}
