<?php

namespace App\Filament\Resources\Parametres;

use App\Filament\Resources\Parametres\Pages\EditParametre;
use App\Filament\Resources\Parametres\Pages\ListParametres;
use App\Models\Parametre;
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


class ParametreResource extends ResourceSuperAdmin
{
    protected static ?string $model = Parametre::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "réglage";

    protected static ?string $pluralModelLabel = "réglages";

    protected static ?string $navigationLabel = "Réglages";

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                TextInput::make('cle')->label('Clé')->disabled()->dehydrated(false),
                TextInput::make('description')->label('Description')->disabled()->dehydrated(false),
                TextInput::make('valeur')->label('Valeur'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cle')->label('Clé')->searchable(),
                TextColumn::make('description')->label('Description'),
                TextColumn::make('valeur')->label('Valeur'),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParametres::route('/'),
            'edit' => EditParametre::route('/{record}/edit'),
        ];
    }
}
