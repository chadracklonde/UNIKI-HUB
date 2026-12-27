<?php

namespace App\Filament\Resources\Ecarts;

use App\Filament\Resources\Ecarts\Pages\ListEcarts;
use App\Filament\Resources\Paiements\PaiementResource;
use App\Filament\Resources\ResourceFinances;
use App\Models\Etudiant;
use App\Models\Paiement;
use App\Services\Rapprochement;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Écarts de rapprochement (F3.5) : paiements à traiter. Les « reçus sans paiement » sont dans l'écran Reçus. */
class EcartResource extends ResourceFinances
{
    protected static ?string $model = Paiement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $modelLabel = 'écart';

    protected static ?string $pluralModelLabel = 'écarts';

    protected static ?string $navigationLabel = 'Écarts';

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 13;

    protected static ?string $slug = 'ecarts';

    public static function getNavigationBadge(): ?string
    {
        $n = Paiement::enEcart()->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->enEcart()->with(['etudiant', 'anneeAcademique']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type_ecart')->label('Type')->badge()->color('danger')
                    ->formatStateUsing(fn ($s) => Paiement::TYPES_ECART[$s] ?? $s),
                TextColumn::make('date_paiement')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('reference_origine')->label('Matricule ou réf. du reçu')->placeholder('—')->searchable(),
                TextColumn::make('etudiant.matricule')->label('Étudiant')->placeholder('Non identifié'),
                TextColumn::make('montant')->label('Montant')->numeric(2, ',', ' '),
                TextColumn::make('devise')->label('Devise'),
                TextColumn::make('reference_banque')->label('Réf. banque')->placeholder('—')->searchable(),
                TextColumn::make('motif_ecart')->label('Motif')->wrap(),
            ])
            ->filters([
                SelectFilter::make('type_ecart')->label("Type d'écart")->options(Paiement::TYPES_ECART),
            ])
            ->recordActions([
                Action::make('rapprocher')->label('Rapprocher')->icon('heroicon-o-link')->color('success')
                    ->modalHeading('Rapprocher manuellement ce paiement')
                    ->modalDescription("Choisissez l'étudiant concerné. Le paiement entre alors dans son reste à payer.")
                    ->schema([
                        Select::make('etudiant_id')->label('Étudiant')->searchable()->required()
                            ->default(fn (Paiement $record) => $record->etudiant_id)
                            ->getSearchResultsUsing(fn (string $search) => Etudiant::where(fn ($q) => $q->where('matricule', 'like', "%{$search}%")
                                ->orWhere('nom', 'like', "%{$search}%")->orWhere('postnom', 'like', "%{$search}%")->orWhere('prenom', 'like', "%{$search}%"))
                                ->limit(20)->get()->mapWithKeys(fn (Etudiant $e) => [$e->id => "{$e->matricule} – {$e->nom_complet}"])->all())
                            ->getOptionLabelUsing(fn ($value) => ($e = Etudiant::withTrashed()->find($value)) ? "{$e->matricule} – {$e->nom_complet}" : null),
                    ])
                    ->action(function (Paiement $record, array $data) {
                        try {
                            app(Rapprochement::class)->rapprocherManuellement($record, Etudiant::withTrashed()->findOrFail($data['etudiant_id']), auth()->user());
                            Notification::make()->title('Paiement rapproché')->success()->send();
                        } catch (DomainException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('reevaluer')->label('Réévaluer')->icon('heroicon-o-arrow-path')->color('gray')
                    ->action(function (Paiement $record) {
                        $p = app(Rapprochement::class)->traiter($record);
                        Notification::make()->title($p->statut_rapprochement === 'rapproche' ? 'Paiement rapproché' : 'Toujours en écart')
                            ->color($p->statut_rapprochement === 'rapproche' ? 'success' : 'warning')->send();
                    }),
                PaiementResource::actionAnnuler(),
            ])
            ->defaultSort('date_paiement', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListEcarts::route('/')];
    }
}
