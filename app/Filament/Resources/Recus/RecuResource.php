<?php

namespace App\Filament\Resources\Recus;

use App\Filament\Resources\Recus\Pages\ListRecus;
use App\Filament\Resources\ResourceFinances;
use App\Models\Recu;
use App\Services\ValidationRecus;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Validation des reçus par le service de contrôle. Le dépôt par l'étudiant viendra avec M4. */
class RecuResource extends ResourceFinances
{
    protected static ?string $model = Recu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?string $modelLabel = 'reçu';

    protected static ?string $pluralModelLabel = 'reçus';

    protected static ?string $navigationLabel = 'Reçus';

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 12;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Déposé le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('etudiant.matricule')->label('Matricule')->searchable(),
                TextColumn::make('etudiant.nom')->label('Nom'),
                TextColumn::make('reference')->label('Référence du reçu')->searchable()->placeholder('—'),
                TextColumn::make('paiement.reference_banque')->label('Paiement lié')->placeholder('Aucun paiement'),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->formatStateUsing(fn ($s) => Recu::STATUTS[$s] ?? $s)
                    ->color(fn ($s) => match ($s) { 'valide' => 'success', 'rejete' => 'danger', default => 'warning' }),
                TextColumn::make('motif_rejet')->label('Motif du rejet')->placeholder('—')->wrap(),
                TextColumn::make('validePar.name')->label('Décidé par')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Statut')->options(Recu::STATUTS),
                Filter::make('sans_paiement')->label('Reçus sans paiement (écart)')->query(fn (Builder $query) => $query->sansPaiement()),
            ])
            ->recordActions([
                Action::make('voir')->label('Voir le fichier')->icon('heroicon-o-eye')
                    ->visible(fn (Recu $r) => $r->fichierExiste())
                    ->url(fn (Recu $r) => route('recus.fichier', $r), shouldOpenInNewTab: true),
                Action::make('valider')->label('Valider')->color('success')->icon('heroicon-o-check-circle')
                    ->visible(fn (Recu $r) => $r->statut === 'en_attente')
                    ->requiresConfirmation()
                    ->action(function (Recu $record) {
                        try {
                            app(ValidationRecus::class)->valider($record, auth()->user());
                            Notification::make()->title('Reçu validé')->success()->send();
                        } catch (DomainException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('rejeter')->label('Rejeter')->color('danger')->icon('heroicon-o-x-circle')
                    ->visible(fn (Recu $r) => $r->statut === 'en_attente')
                    ->modalHeading('Rejeter ce reçu ?')
                    ->schema([Textarea::make('motif')->label('Motif du rejet (visible par l\'étudiant)')->required()])
                    ->action(function (Recu $record, array $data) {
                        try {
                            app(ValidationRecus::class)->rejeter($record, auth()->user(), $data['motif']);
                            Notification::make()->title('Reçu rejeté')->success()->send();
                        } catch (DomainException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['etudiant', 'paiement', 'validePar']);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecus::route('/')];
    }
}
