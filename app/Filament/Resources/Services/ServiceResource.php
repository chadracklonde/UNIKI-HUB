<?php

namespace App\Filament\Resources\Services;

use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Models\Service;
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


class ServiceResource extends ResourceSuperAdmin
{
    protected static ?string $model = Service::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "service";

    protected static ?string $pluralModelLabel = "services";

    protected static ?string $navigationLabel = "Services";

    protected static string|\UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                TextInput::make('nom')->label('Nom')->required(),
                TextInput::make('sigle')->label('Sigle'),
                Select::make('parent_id')->label('Rattaché à')->relationship('parent', 'nom')->searchable()->preload(),
                Toggle::make('actif')->label('Actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nom')->label('Nom')->searchable(),
                TextColumn::make('sigle')->label('Sigle'),
                TextColumn::make('parent.nom')->label('Rattaché à'),
                IconColumn::make('actif')->label('Actif')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/create'),
            'edit' => EditService::route('/{record}/edit'),
        ];
    }
}
