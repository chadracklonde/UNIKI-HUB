<?php

namespace App\Filament\Resources\StatutsPersonnel;

use App\Filament\Resources\ResourceSuperAdmin;
use App\Filament\Resources\StatutsPersonnel\Pages\CreateStatutPersonnel;
use App\Filament\Resources\StatutsPersonnel\Pages\EditStatutPersonnel;
use App\Filament\Resources\StatutsPersonnel\Pages\ListStatutsPersonnel;
use App\Models\StatutPersonnel;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Statuts du personnel : liste définie par le super administrateur, jamais en dur. */
class StatutPersonnelResource extends ResourceSuperAdmin
{
    protected static ?string $model = StatutPersonnel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $slug = 'statuts-personnel';

    protected static ?string $modelLabel = 'statut du personnel';

    protected static ?string $pluralModelLabel = 'statuts du personnel';

    protected static ?string $navigationLabel = 'Statuts du personnel';

    protected static string|\UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('libelle')->label('Libellé')->required()->unique(ignoreRecord: true),
            TextInput::make('ordre')->label('Ordre')->numeric()->default(0),
            Toggle::make('actif')->label('Actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('libelle')->label('Libellé')->searchable(),
                TextColumn::make('ordre')->label('Ordre'),
                IconColumn::make('actif')->label('Actif')->boolean(),
            ])
            ->defaultSort('ordre')
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStatutsPersonnel::route('/'),
            'create' => CreateStatutPersonnel::route('/create'),
            'edit' => EditStatutPersonnel::route('/{record}/edit'),
        ];
    }
}
