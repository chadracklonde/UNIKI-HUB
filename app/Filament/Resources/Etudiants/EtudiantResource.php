<?php

namespace App\Filament\Resources\Etudiants;

use App\Filament\Resources\Etudiants\Pages\CreateEtudiant;
use App\Filament\Resources\Etudiants\Pages\EditEtudiant;
use App\Filament\Resources\Etudiants\Pages\ListEtudiants;
use App\Filament\Resources\Etudiants\RelationManagers\InscriptionsRelationManager;
use App\Filament\Resources\Etudiants\RelationManagers\PaiementsRelationManager;
use App\Filament\Resources\Etudiants\RelationManagers\SituationFinanciereRelationManager;
use App\Filament\Support\ChoixAuditoire;
use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Support\Matricule;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EtudiantResource extends Resource
{
    protected static ?string $model = Etudiant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $modelLabel = 'étudiant';

    protected static ?string $pluralModelLabel = 'étudiants';

    protected static ?string $navigationLabel = 'Étudiants';

    protected static string|\UnitEnum|null $navigationGroup = 'Scolarité';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'matricule';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'scolarite']) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identité')->columns(2)->schema([
                TextInput::make('matricule')
                    ->label('Matricule')
                    ->unique(ignoreRecord: true)
                    ->required(fn (string $operation) => $operation === 'edit' || ! Matricule::format())
                    ->helperText(fn () => Matricule::format()
                        ? 'Laisser vide pour le générer automatiquement (format : '.Matricule::format().').'
                        : "Aucun format de matricule défini dans les réglages : à saisir à la main."),
                Select::make('statut')->label('Statut')->options(Etudiant::STATUTS)->default('inscrit')->required(),
                TextInput::make('nom')->label('Nom')->required(),
                TextInput::make('postnom')->label('Postnom'),
                TextInput::make('prenom')->label('Prénom'),
                Select::make('sexe')->label('Sexe')->options(Etudiant::SEXES)->required(),
                DatePicker::make('date_naissance')->label('Date de naissance')->maxDate(now()),
                TextInput::make('lieu_naissance')->label('Lieu de naissance'),
                TextInput::make('province_origine')->label("Province d'origine"),
                TextInput::make('telephone')->label('Téléphone')->tel(),
                TextInput::make('email')->label('E-mail')->email(),
            ]),

            // Première inscription, à la création seulement (ensuite : onglet « Inscriptions »).
            Section::make('Inscription')->columns(2)->visibleOn('create')->schema([
                Select::make('annee_academique_id')
                    ->label('Année académique')
                    ->options(fn () => AnneeAcademique::where('cloturee', false)->orderByDesc('debut')->pluck('libelle', 'id'))
                    ->default(fn () => AnneeAcademique::where('en_cours', true)->value('id'))
                    ->required(),
                ...ChoixAuditoire::champs(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('matricule')->label('Matricule')->searchable()->sortable(),
                TextColumn::make('nom_complet')->label('Nom')->searchable(['nom', 'postnom', 'prenom']),
                TextColumn::make('sexe')->label('Sexe')->formatStateUsing(fn ($state) => $state),
                TextColumn::make('derniereInscription.auditoire.faculte.sigle')->label('Faculté'),
                TextColumn::make('derniereInscription.auditoire.intitule')->label('Auditoire'),
                TextColumn::make('derniereInscription.anneeAcademique.libelle')->label('Année'),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->formatStateUsing(fn ($state) => Etudiant::STATUTS[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'inscrit' => 'success', 'diplome' => 'info', 'abandon' => 'danger', default => 'warning',
                    }),
                TextColumn::make('province_origine')->label('Province')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Statut')->options(Etudiant::STATUTS),
                SelectFilter::make('sexe')->label('Sexe')->options(Etudiant::SEXES),
                SelectFilter::make('province_origine')->label("Province d'origine")
                    ->options(fn () => Etudiant::whereNotNull('province_origine')->distinct()->orderBy('province_origine')->pluck('province_origine', 'province_origine')),
                Filter::make('inscription')
                    ->label('Inscription')
                    ->schema([
                        Select::make('annee_academique_id')->label('Année académique')
                            ->options(fn () => AnneeAcademique::orderByDesc('debut')->pluck('libelle', 'id')),
                        Select::make('faculte_id')->label('Faculté')
                            ->options(fn () => Faculte::orderBy('nom')->pluck('nom', 'id'))->live(),
                        Select::make('auditoire_id')->label('Auditoire')
                            ->options(fn ($get) => Auditoire::when($get('faculte_id'), fn ($q, $f) => $q->where('faculte_id', $f))
                                ->orderBy('ordre')->get()->mapWithKeys(fn ($a) => [$a->id => $a->libelle_complet])),
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['annee_academique_id'] ?? null) || filled($data['faculte_id'] ?? null) || filled($data['auditoire_id'] ?? null),
                        fn ($q) => $q->whereHas('inscriptions', function ($i) use ($data) {
                            $i->when($data['annee_academique_id'] ?? null, fn ($x, $v) => $x->where('annee_academique_id', $v))
                                ->when($data['auditoire_id'] ?? null, fn ($x, $v) => $x->where('auditoire_id', $v))
                                ->when($data['faculte_id'] ?? null, fn ($x, $v) => $x->whereHas('auditoire', fn ($a) => $a->where('faculte_id', $v)));
                        })
                    )),
                TrashedFilter::make()->label('Archivés'),
            ])
            ->recordActions([
                EditAction::make()->label('Ouvrir'),
                DeleteAction::make()->label('Archiver')->modalHeading('Archiver cet étudiant ?'),
                RestoreAction::make()->label('Restaurer'),
            ])
            ->defaultSort('nom');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['derniereInscription.auditoire.faculte', 'derniereInscription.anneeAcademique']);
    }

    public static function getRelations(): array
    {
        return [InscriptionsRelationManager::class, SituationFinanciereRelationManager::class, PaiementsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEtudiants::route('/'),
            'create' => CreateEtudiant::route('/create'),
            'edit' => EditEtudiant::route('/{record}/edit'),
        ];
    }
}
