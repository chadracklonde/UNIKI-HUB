<?php

namespace App\Filament\Resources\Paiements;

use App\Filament\Resources\Paiements\Pages\CreatePaiement;
use App\Filament\Resources\Paiements\Pages\ListPaiements;
use App\Filament\Resources\ResourceFinances;
use App\Models\Devise;
use App\Models\Etudiant;
use App\Models\FraisConnexe;
use App\Models\Paiement;
use App\Services\DepotRecu;
use App\Services\PreuvePaiement;
use App\Services\Rapprochement;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PaiementResource extends ResourceFinances
{
    protected static ?string $model = Paiement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'paiement';

    protected static ?string $pluralModelLabel = 'paiements';

    protected static ?string $navigationLabel = 'Paiements';

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 10;

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('etudiant_id')
                ->label('Étudiant')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search) => Etudiant::where(fn ($q) => $q->where('matricule', 'like', "%{$search}%")
                    ->orWhere('nom', 'like', "%{$search}%")->orWhere('postnom', 'like', "%{$search}%")->orWhere('prenom', 'like', "%{$search}%"))
                    ->limit(20)->get()->mapWithKeys(fn (Etudiant $e) => [$e->id => "{$e->matricule} – {$e->nom_complet}"])->all())
                ->getOptionLabelUsing(fn ($value) => ($e = Etudiant::withTrashed()->find($value)) ? "{$e->matricule} – {$e->nom_complet}" : null)
                ->required(),
            TextInput::make('montant')->label('Montant')->numeric()->minValue(0.01)->required(),
            Select::make('devise')->label('Devise')->options(fn () => Devise::where('actif', true)->pluck('code', 'code'))->required(),
            DatePicker::make('date_paiement')->label('Date du paiement')->maxDate(now())->default(now())->required(),
            TextInput::make('reference_banque')->label('Référence banque (facultative)')->unique(ignoreRecord: true),
            static::champPreuve()->label('Preuve du paiement (photo ou scan, facultative)'),
            Select::make('frais_connexe_id')->label('Frais connexe visé (facultatif)')
                ->options(fn () => FraisConnexe::with('anneeAcademique')->orderByDesc('annee_academique_id')->get()
                    ->mapWithKeys(fn ($c) => [$c->id => "{$c->libelle} ({$c->anneeAcademique->libelle})"])->all()),
        ]);
    }

    /** Champ de preuve (photo ou PDF), partagé par la saisie d'un paiement et l'action « Joindre une preuve ». */
    public static function champPreuve(): FileUpload
    {
        // Pas d'attribut `capture` : il peut empêcher de choisir un PDF sur certains téléphones (décision de Chadrack : photo OU PDF).
        return FileUpload::make('preuve')
            ->label('Preuve du paiement (photo ou scan)')
            ->helperText('Photo (JPEG, PNG, WebP) ou PDF, 5 Mo au plus. Les photos sont réduites automatiquement (1 600 px). Sur téléphone, le sélecteur propose l\'appareil photo ou les fichiers.')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            ->maxSize(DepotRecu::TAILLE_MAX_KO)
            ->storeFiles(false); // le fichier est traité et rangé par PreuvePaiement (disque privé, nom aléatoire)
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date_paiement')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('etudiant.matricule')->label('Matricule')->placeholder('—')->searchable(),
                TextColumn::make('etudiant.nom')->label('Nom')->placeholder('—'),
                TextColumn::make('montant')->label('Montant')->numeric(2, ',', ' ')->sortable(),
                TextColumn::make('devise')->label('Devise'),
                TextColumn::make('anneeAcademique.libelle')->label('Année')->placeholder('—'),
                TextColumn::make('reference_banque')->label('Réf. banque')->searchable()->placeholder('—'),
                TextColumn::make('source')->label('Source')->formatStateUsing(fn ($s) => Paiement::SOURCES[$s] ?? $s)->toggleable(),
                TextColumn::make('statut_rapprochement')->label('Statut')->badge()
                    ->formatStateUsing(fn (Paiement $p) => $p->estAnnule() ? 'Annulé' : (Paiement::STATUTS[$p->statut_rapprochement] ?? $p->statut_rapprochement))
                    ->color(fn (Paiement $p) => $p->estAnnule() ? 'gray' : match ($p->statut_rapprochement) {
                        'rapproche' => 'success', 'ecart' => 'danger', default => 'warning',
                    }),
                TextColumn::make('type_ecart')->label("Type d'écart")->formatStateUsing(fn ($s) => Paiement::TYPES_ECART[$s] ?? $s)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('statut_rapprochement')->label('Statut')->options(Paiement::STATUTS),
                SelectFilter::make('type_ecart')->label("Type d'écart")->options(Paiement::TYPES_ECART),
                SelectFilter::make('source')->label('Source')->options(Paiement::SOURCES),
                SelectFilter::make('devise')->label('Devise')->options(fn () => Devise::pluck('code', 'code')),
                SelectFilter::make('annee_academique_id')->label('Année')->relationship('anneeAcademique', 'libelle'),
                Filter::make('annules')->label('Annulés seulement')->query(fn (Builder $query) => $query->whereNotNull('annule_le')),
            ])
            ->recordActions([
                static::actionJoindrePreuve(),
                static::actionAnnuler(),
            ])
            ->defaultSort('date_paiement', 'desc');
    }

    /**
     * Joint une preuve à un paiement existant (saisi ou importé de la banque) qui n'en a pas, ou dont le reçu a été rejeté.
     * Contrôles du fichier, rôle et journalisation : tout est dans PreuvePaiement (aucun doublon de règles ici).
     */
    public static function actionJoindrePreuve(): Action
    {
        return Action::make('joindre_preuve')
            ->label('Joindre une preuve')
            ->icon('heroicon-o-paper-clip')
            ->visible(fn (Paiement $p) => (auth()->user()?->aUnRoleOuAdmin('controle_recus') ?? false)
                && ! $p->estAnnule()
                && ! $p->recus()->where('statut', '!=', 'rejete')->exists())
            ->modalHeading('Joindre une preuve de paiement')
            ->modalDescription('Photo ou PDF du reçu bancaire. La preuve crée un reçu validé, lié à ce paiement.')
            ->schema([static::champPreuve()->required()])
            ->action(function (Paiement $record, array $data) {
                if (! $record->etudiant_id) {
                    Notification::make()->title("Ce paiement n'a pas d'étudiant identifié : rapprochez-le d'abord (écran Écarts), puis joignez la preuve.")->danger()->send();

                    return;
                }
                try {
                    app(PreuvePaiement::class)->joindre($record, $data['preuve'], auth()->user());
                    Notification::make()->title('Preuve jointe : reçu validé enregistré')->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function actionAnnuler(): Action
    {
        return Action::make('annuler')
            ->label('Annuler')
            ->color('danger')
            ->icon('heroicon-o-x-circle')
            ->visible(fn (Paiement $p) => ! $p->estAnnule())
            ->modalHeading('Annuler ce paiement ?')
            ->modalDescription("Le paiement n'est jamais supprimé : il reste dans l'historique mais sort du calcul du reste à payer.")
            ->schema([Textarea::make('motif')->label("Motif de l'annulation")->required()])
            ->action(function (Paiement $record, array $data) {
                try {
                    app(Rapprochement::class)->annuler($record, $data['motif']);
                    Notification::make()->title('Paiement annulé')->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['etudiant', 'anneeAcademique']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPaiements::route('/'),
            'create' => CreatePaiement::route('/create'),
        ];
    }
}
