<?php

namespace App\Filament\Resources\Promotions;

use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Models\Promotion;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;


class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "promotion";

    protected static ?string $pluralModelLabel = "promotions";

    protected static ?string $navigationLabel = "Promotions";

    protected static string|\UnitEnum|null $navigationGroup = 'Structure';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                Select::make('auditoire_id')->label('Auditoire')->relationship('auditoire', 'intitule')->getOptionLabelFromRecordUsing(fn ($record) => $record->faculte->sigle.' – '.$record->intitule)->required()->searchable()->preload(),
                TextInput::make('libelle')->label('Libellé')->required(),
                TextInput::make('ordre')->label('Ordre')->numeric()->default(0),
                Toggle::make('actif')->label('Active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('auditoire.faculte.sigle')->label('Faculté'),
                TextColumn::make('auditoire.intitule')->label('Auditoire')->searchable(),
                TextColumn::make('libelle')->label('Libellé')->searchable(),
                TextColumn::make('ordre')->label('Ordre')->sortable(),
                IconColumn::make('actif')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/create'),
            'edit' => EditPromotion::route('/{record}/edit'),
        ];
    }
}
