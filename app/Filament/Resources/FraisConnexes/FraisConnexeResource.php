<?php

namespace App\Filament\Resources\FraisConnexes;

use App\Filament\Resources\FraisConnexes\Pages\EditFraisConnexe;
use App\Filament\Resources\FraisConnexes\Pages\ListFraisConnexes;
use App\Filament\Resources\FraisConnexes\Pages\CreateFraisConnexe;
use App\Models\FraisConnexe;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use App\Filament\Resources\ResourceSuperAdmin;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use App\Models\Departement;


class FraisConnexeResource extends ResourceSuperAdmin
{
    protected static ?string $model = FraisConnexe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "frais connexe";

    protected static ?string $pluralModelLabel = "frais connexes";

    protected static ?string $navigationLabel = "Frais connexes";

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                Select::make('annee_academique_id')->label('Année académique')->relationship('anneeAcademique', 'libelle', fn ($query) => $query->where('cloturee', false))->required(),
                Select::make('faculte_id')->label('Faculté (vide = toutes)')->relationship('faculte', 'nom')->searchable()->preload()
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get) {
                        // Le département choisi doit appartenir à la faculté : sinon on le vide.
                        if ($get('departement_id') && Departement::whereKey($get('departement_id'))->value('faculte_id') !== (int) $get('faculte_id')) {
                            $set('departement_id', null);
                        }
                    }),
                Select::make('departement_id')->label('Département (vide = tous)')
                    ->options(fn (Get $get) => Departement::where('actif', true)
                        ->when($get('faculte_id'), fn ($q, $f) => $q->where('faculte_id', $f))
                        ->orderBy('nom')->get()
                        ->mapWithKeys(fn (Departement $d) => [$d->id => $get('faculte_id') ? $d->nom : "{$d->faculte->sigle} – {$d->nom}"])->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state) {
                        // Choisir un département rattache aussi la faculté (un département n'a qu'une faculté).
                        if ($state) {
                            $set('faculte_id', Departement::whereKey($state)->value('faculte_id'));
                        }
                    })
                    ->helperText('Le frais ne concerne que les étudiants des auditoires de ce département.'),
                // Ancien réglage (avant la décision « faculté et département seulement ») : jamais saisissable, mais respecté dans le calcul.
                Text::make(fn (?FraisConnexe $record) => 'Ancien réglage conservé : ce frais est limité à l\'auditoire « '.$record?->auditoire?->intitule.' ». Il n\'est plus modifiable et continue de s\'appliquer aux inscriptions existantes.')
                    ->visible(fn (?FraisConnexe $record) => $record?->auditoire_id !== null),
                TextInput::make('libelle')->label('Libellé')->required(),
                TextInput::make('montant')->label('Montant')->numeric()->required()->minValue(0),
                Select::make('devise')->label('Devise')->options(fn () => \App\Models\Devise::pluck('code', 'code'))->default('USD')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('anneeAcademique.libelle')->label('Année')->sortable(),
                TextColumn::make('libelle')->label('Libellé')->searchable(),
                TextColumn::make('faculte.sigle')->label('Faculté')->placeholder('Toutes'),
                TextColumn::make('departement.nom')->label('Département')->placeholder('Tous'),
                TextColumn::make('montant')->label('Montant')->numeric(2),
                TextColumn::make('devise')->label('Devise'),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return ! $record->anneeAcademique?->cloturee;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFraisConnexes::route('/'),
            'create' => CreateFraisConnexe::route('/create'),
            'edit' => EditFraisConnexe::route('/{record}/edit'),
        ];
    }
}
