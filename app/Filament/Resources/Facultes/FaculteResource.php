<?php

namespace App\Filament\Resources\Facultes;

use App\Filament\Resources\Facultes\Pages\EditFaculte;
use App\Filament\Resources\Facultes\Pages\ListFacultes;
use App\Filament\Resources\Facultes\Pages\CreateFaculte;
use App\Models\Faculte;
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


class FaculteResource extends ResourceSuperAdmin
{
    protected static ?string $model = Faculte::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "faculté";

    protected static ?string $pluralModelLabel = "facultés";

    protected static ?string $navigationLabel = "Facultés";

    protected static string|\UnitEnum|null $navigationGroup = 'Structure';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                TextInput::make('nom')->label('Nom')->required(),
                TextInput::make('sigle')->label('Sigle')->required()->unique(ignoreRecord: true),
                Toggle::make('actif')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nom')->label('Nom')->searchable(),
                TextColumn::make('sigle')->label('Sigle')->searchable(),
                IconColumn::make('actif')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFacultes::route('/'),
            'create' => CreateFaculte::route('/create'),
            'edit' => EditFaculte::route('/{record}/edit'),
        ];
    }
}
