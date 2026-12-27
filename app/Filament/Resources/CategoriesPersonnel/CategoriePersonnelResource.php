<?php

namespace App\Filament\Resources\CategoriesPersonnel;

use App\Filament\Resources\CategoriesPersonnel\Pages\EditCategoriePersonnel;
use App\Filament\Resources\CategoriesPersonnel\Pages\ListCategoriesPersonnel;
use App\Filament\Resources\CategoriesPersonnel\Pages\CreateCategoriePersonnel;
use App\Models\CategoriePersonnel;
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


class CategoriePersonnelResource extends ResourceSuperAdmin
{
    protected static ?string $model = CategoriePersonnel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $slug = 'categories-personnel';

    protected static ?string $modelLabel = "catégorie de personnel";

    protected static ?string $pluralModelLabel = "catégories de personnel";

    protected static ?string $navigationLabel = "Catégories de personnel";

    protected static string|\UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                TextInput::make('libelle')->label('Libellé')->required(),
                TextInput::make('prefixe_matricule')->label('Préfixe du matricule')->required()->maxLength(10)->unique(ignoreRecord: true),
                Select::make('groupe')->label('Groupe (statistiques)')->options(\App\Models\CategoriePersonnel::GROUPES)->required(),
                TextInput::make('ordre')->label('Ordre')->numeric()->default(0),
                Toggle::make('actif')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('libelle')->label('Libellé')->searchable(),
                TextColumn::make('prefixe_matricule')->label('Préfixe'),
                TextColumn::make('groupe')->label('Groupe')->formatStateUsing(fn ($state) => \App\Models\CategoriePersonnel::GROUPES[$state] ?? $state),
                IconColumn::make('actif')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategoriesPersonnel::route('/'),
            'create' => CreateCategoriePersonnel::route('/create'),
            'edit' => EditCategoriePersonnel::route('/{record}/edit'),
        ];
    }
}
