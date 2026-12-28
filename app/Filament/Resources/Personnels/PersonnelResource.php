<?php

namespace App\Filament\Resources\Personnels;

use App\Filament\Resources\Personnels\Pages\CreatePersonnel;
use App\Filament\Resources\Personnels\Pages\EditPersonnel;
use App\Filament\Resources\Personnels\Pages\ListPersonnels;
use App\Filament\Resources\Personnels\Pages\ViewPersonnel;
use App\Models\CategoriePersonnel;
use App\Models\Faculte;
use App\Models\Personnel;
use App\Models\Service;
use App\Models\StatutPersonnel;
use App\Models\User;
use App\Support\MatriculePersonnel;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Situation du personnel (M2). Écriture : super administrateur seul.
 * Lecture : comité (liste générale) et chef de service (son service uniquement, d'après sa propre fiche).
 */
class PersonnelResource extends Resource
{
    protected static ?string $model = Personnel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'membre du personnel';

    protected static ?string $pluralModelLabel = 'personnel';

    protected static ?string $navigationLabel = 'Personnel';

    protected static string|\UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'matricule';

    private static function utilisateur(): ?User
    {
        return auth()->user();
    }

    public static function peutEcrire(): bool
    {
        return self::utilisateur()?->hasRole('super_admin') ?? false;
    }

    public static function voitToutLePersonnel(): bool
    {
        return self::utilisateur()?->hasAnyRole(['super_admin', 'comite']) ?? false;
    }

    public static function canAccess(): bool
    {
        return self::utilisateur()?->hasAnyRole(['super_admin', 'comite', 'chef_de_service']) ?? false;
    }

    public static function canCreate(): bool { return self::peutEcrire(); }
    public static function canEdit(Model $record): bool { return self::peutEcrire(); }
    public static function canDelete(Model $record): bool { return self::peutEcrire(); }
    public static function canDeleteAny(): bool { return self::peutEcrire(); }
    public static function canRestore(Model $record): bool { return self::peutEcrire(); }
    public static function canRestoreAny(): bool { return self::peutEcrire(); }
    public static function canForceDelete(Model $record): bool { return false; }
    public static function canForceDeleteAny(): bool { return false; }

    /** Service du chef de service connecté : celui de sa propre fiche (lien personnels.user_id). */
    public static function serviceDuChef(): ?int
    {
        $user = self::utilisateur();

        return $user ? Personnel::where('user_id', $user->id)->value('service_id') : null;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['categorie', 'statut', 'service', 'faculte']);

        if (self::voitToutLePersonnel()) {
            return $query;
        }

        $service = self::serviceDuChef();

        // Chef de service sans fiche ou sans service : il ne voit rien (jamais « tout par défaut »).
        return $service ? $query->where('service_id', $service) : $query->whereRaw('1 = 0');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identité')->columns(2)->schema([
                TextInput::make('matricule')
                    ->label('Matricule')
                    ->unique(ignoreRecord: true)
                    ->required(fn (string $operation) => $operation === 'edit' || ! MatriculePersonnel::format())
                    ->helperText(fn () => MatriculePersonnel::format()
                        ? 'Laisser vide pour le générer automatiquement (format : '.MatriculePersonnel::format().').'
                        : 'Aucun format de matricule du personnel défini dans les réglages : à saisir à la main.'),
                TextInput::make('nom')->label('Nom')->required(),
                TextInput::make('postnom')->label('Postnom'),
                TextInput::make('prenom')->label('Prénom'),
                Select::make('sexe')->label('Sexe')->options(Personnel::SEXES)->required(),
                DatePicker::make('date_naissance')->label('Date de naissance')->maxDate(now()),
                TextInput::make('telephone')->label('Téléphone')->tel(),
                TextInput::make('email')->label('E-mail')->email(),
            ]),
            Section::make('Situation')->columns(2)->schema([
                Select::make('categorie_personnel_id')->label('Catégorie')->required()
                    ->options(fn (?Personnel $record) => CategoriePersonnel::where('actif', true)
                        ->when($record?->categorie_personnel_id, fn ($q, $id) => $q->orWhere('id', $id))
                        ->orderBy('ordre')->orderBy('libelle')->pluck('libelle', 'id')),
                TextInput::make('grade')->label('Grade'),
                TextInput::make('fonction')->label('Fonction'),
                Select::make('statut_personnel_id')->label('Statut')
                    ->options(fn (?Personnel $record) => StatutPersonnel::where('actif', true)
                        ->when($record?->statut_personnel_id, fn ($q, $id) => $q->orWhere('id', $id))
                        ->orderBy('ordre')->orderBy('libelle')->pluck('libelle', 'id'))
                    ->helperText('Les statuts sont définis par le super administrateur (Personnel → Statuts du personnel).'),
                DatePicker::make('date_entree')->label("Date d'entrée"),
            ]),
            Section::make('Rattachement')->description('Un service, une faculté, ou les deux : au moins l\'un des deux.')->columns(2)->schema([
                Select::make('service_id')->label('Service')->searchable()->live()
                    ->options(fn () => Service::where('actif', true)->orderBy('nom')->pluck('nom', 'id'))
                    ->required(fn ($get) => ! Personnel::aUnRattachement(null, $get('faculte_id'))),
                Select::make('faculte_id')->label('Faculté')->searchable()->live()
                    ->options(fn () => Faculte::where('actif', true)->orderBy('nom')->pluck('nom', 'id'))
                    ->required(fn ($get) => ! Personnel::aUnRattachement($get('service_id'), null)),
                Select::make('user_id')->label('Compte utilisateur lié')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => User::where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->limit(30)->pluck('name', 'id'))
                    ->getOptionLabelUsing(fn ($value) => User::find($value)?->name)
                    ->unique(ignoreRecord: true)
                    ->helperText('Nécessaire pour qu\'un chef de service voie son service (et plus tard pour que le membre consulte sa fiche).'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('matricule')->label('Matricule')->searchable()->sortable(),
                TextColumn::make('nom_complet')->label('Nom')->searchable(['nom', 'postnom', 'prenom']),
                TextColumn::make('categorie.libelle')->label('Catégorie'),
                TextColumn::make('categorie.groupe')->label('Groupe')
                    ->formatStateUsing(fn ($state) => CategoriePersonnel::GROUPES[$state] ?? $state)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('fonction')->label('Fonction')->searchable(),
                TextColumn::make('statut.libelle')->label('Statut')->badge(),
                TextColumn::make('service.nom')->label('Service'),
                TextColumn::make('faculte.sigle')->label('Faculté'),
            ])
            ->filters([
                SelectFilter::make('categorie_personnel_id')->label('Catégorie')
                    ->options(fn () => CategoriePersonnel::orderBy('ordre')->orderBy('libelle')->pluck('libelle', 'id')),
                SelectFilter::make('groupe')->label('Groupe')
                    ->options(CategoriePersonnel::GROUPES)
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn ($q, $groupe) => $q->whereHas('categorie', fn ($c) => $c->where('groupe', $groupe))
                    )),
                SelectFilter::make('service_id')->label('Service')
                    ->options(fn () => Service::orderBy('nom')->pluck('nom', 'id')),
                SelectFilter::make('faculte_id')->label('Faculté')
                    ->options(fn () => Faculte::orderBy('nom')->pluck('nom', 'id')),
                SelectFilter::make('statut_personnel_id')->label('Statut')
                    ->options(fn () => StatutPersonnel::orderBy('ordre')->orderBy('libelle')->pluck('libelle', 'id')),
                SelectFilter::make('sexe')->label('Sexe')->options(Personnel::SEXES),
                TrashedFilter::make()->label('Archivés')->visible(fn () => self::peutEcrire()),
            ])
            ->recordActions([
                ViewAction::make()->label('Consulter'),
                EditAction::make()->label('Modifier'),
                DeleteAction::make()->label('Archiver')->modalHeading('Archiver cette fiche ?'),
                RestoreAction::make()->label('Restaurer'),
            ])
            ->defaultSort('nom');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPersonnels::route('/'),
            'create' => CreatePersonnel::route('/create'),
            'view' => ViewPersonnel::route('/{record}'),
            'edit' => EditPersonnel::route('/{record}/edit'),
        ];
    }
}
