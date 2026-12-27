<?php

namespace App\Filament\Resources\Auditoires;

use App\Filament\Resources\Auditoires\Pages\EditAuditoire;
use App\Filament\Resources\Auditoires\Pages\ListAuditoires;
use App\Filament\Resources\Auditoires\Pages\CreateAuditoire;
use App\Models\Auditoire;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class AuditoireResource extends ResourceSuperAdmin
{
    protected static ?string $model = Auditoire::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "auditoire";

    protected static ?string $pluralModelLabel = "auditoires";

    protected static ?string $navigationLabel = "Auditoires (promotions)";

    protected static string|\UnitEnum|null $navigationGroup = 'Structure';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                Select::make('faculte_id')->label('Faculté')->relationship('faculte', 'nom')->required()->searchable()->preload()->live()->afterStateUpdated(fn (Set $set) => $set('departement_id', null)),
                Select::make('departement_id')->label('Département')->relationship('departement', 'nom', fn ($query, Get $get) => $query->where('faculte_id', $get('faculte_id')))->searchable()->preload()->helperText("Laisser vide si l'auditoire dépend directement de la faculté."),
                TextInput::make('intitule')->label('Intitulé')->required(),
                TextInput::make('niveau')->label("Niveau d'études")->required(),
                TextInput::make('ordre')->label('Ordre')->numeric()->default(0),
                Toggle::make('actif')->label('Actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('faculte.sigle')->label('Faculté')->sortable(),
                TextColumn::make('intitule')->label('Intitulé')->searchable(),
                TextColumn::make('niveau')->label('Niveau'),
                TextColumn::make('ordre')->label('Ordre')->sortable(),
                IconColumn::make('actif')->label('Actif')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditoires::route('/'),
            'create' => CreateAuditoire::route('/create'),
            'edit' => EditAuditoire::route('/{record}/edit'),
        ];
    }
}
