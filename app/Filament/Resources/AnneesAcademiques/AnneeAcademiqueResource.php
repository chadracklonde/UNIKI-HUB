<?php

namespace App\Filament\Resources\AnneesAcademiques;

use App\Filament\Resources\AnneesAcademiques\Pages\EditAnneeAcademique;
use App\Filament\Resources\AnneesAcademiques\Pages\ListAnneesAcademiques;
use App\Filament\Resources\AnneesAcademiques\Pages\CreateAnneeAcademique;
use App\Models\AnneeAcademique;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use App\Filament\Resources\ResourceSuperAdmin;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;


class AnneeAcademiqueResource extends ResourceSuperAdmin
{
    protected static ?string $model = AnneeAcademique::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $slug = 'annees-academiques';

    protected static ?string $modelLabel = "année académique";

    protected static ?string $pluralModelLabel = "années académiques";

    protected static ?string $navigationLabel = "Années académiques";

    protected static string|\UnitEnum|null $navigationGroup = 'Structure';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                TextInput::make('libelle')->label('Libellé (ex. 2026-2027)')->required()->unique(ignoreRecord: true),
                DatePicker::make('debut')->label('Début')->required(),
                DatePicker::make('fin')->label('Fin')->required()->after('debut'),
                Toggle::make('en_cours')->label('Année en cours'),
                Toggle::make('cloturee')->label('Clôturée (verrouille les frais)'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('libelle')->label('Année')->searchable(),
                TextColumn::make('debut')->label('Début')->date('d/m/Y'),
                TextColumn::make('fin')->label('Fin')->date('d/m/Y'),
                IconColumn::make('en_cours')->label('En cours')->boolean(),
                IconColumn::make('cloturee')->label('Clôturée')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnneesAcademiques::route('/'),
            'create' => CreateAnneeAcademique::route('/create'),
            'edit' => EditAnneeAcademique::route('/{record}/edit'),
        ];
    }
}
