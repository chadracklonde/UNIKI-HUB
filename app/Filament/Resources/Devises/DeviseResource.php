<?php

namespace App\Filament\Resources\Devises;

use App\Filament\Resources\Devises\Pages\EditDevise;
use App\Filament\Resources\Devises\Pages\ListDevises;
use App\Filament\Resources\Devises\Pages\CreateDevise;
use App\Models\Devise;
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


class DeviseResource extends ResourceSuperAdmin
{
    protected static ?string $model = Devise::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "devise";

    protected static ?string $pluralModelLabel = "devises";

    protected static ?string $navigationLabel = "Devises";

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                TextInput::make('code')->label('Code (USD, CDF)')->required()->maxLength(3)->unique(ignoreRecord: true),
                TextInput::make('nom')->label('Nom')->required(),
                TextInput::make('symbole')->label('Symbole'),
                Toggle::make('reference')->label('Devise de référence'),
                Toggle::make('actif')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Code'),
                TextColumn::make('nom')->label('Nom'),
                IconColumn::make('reference')->label('Référence')->boolean(),
                IconColumn::make('actif')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDevises::route('/'),
            'create' => CreateDevise::route('/create'),
            'edit' => EditDevise::route('/{record}/edit'),
        ];
    }
}
