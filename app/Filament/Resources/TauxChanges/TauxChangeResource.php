<?php

namespace App\Filament\Resources\TauxChanges;

use App\Filament\Resources\TauxChanges\Pages\EditTauxChange;
use App\Filament\Resources\TauxChanges\Pages\ListTauxChanges;
use App\Filament\Resources\TauxChanges\Pages\CreateTauxChange;
use App\Models\TauxChange;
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


class TauxChangeResource extends ResourceSuperAdmin
{
    protected static ?string $model = TauxChange::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "taux de change";

    protected static ?string $pluralModelLabel = "taux de change";

    protected static ?string $navigationLabel = "Taux de change";

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                Select::make('devise_source')->label('Devise source')->options(fn () => \App\Models\Devise::pluck('code', 'code'))->required(),
                Select::make('devise_cible')->label('Devise cible')->options(fn () => \App\Models\Devise::pluck('code', 'code'))->required(),
                TextInput::make('taux')->label('Taux')->numeric()->required()->minValue(0.0001),
                DatePicker::make('date_debut')->label('Valable du')->required(),
                DatePicker::make('date_fin')->label("Jusqu'au (vide = sans fin)")->afterOrEqual('date_debut'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('devise_source')->label('De'),
                TextColumn::make('devise_cible')->label('Vers'),
                TextColumn::make('taux')->label('Taux'),
                TextColumn::make('date_debut')->label('Du')->date('d/m/Y')->sortable(),
                TextColumn::make('date_fin')->label('Au')->date('d/m/Y'),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTauxChanges::route('/'),
            'create' => CreateTauxChange::route('/create'),
            'edit' => EditTauxChange::route('/{record}/edit'),
        ];
    }
}
