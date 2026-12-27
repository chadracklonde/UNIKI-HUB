<?php

namespace App\Filament\Resources\Frais;

use App\Filament\Resources\Frais\Pages\EditFrais;
use App\Filament\Resources\Frais\Pages\ListFrais;
use App\Filament\Resources\Frais\Pages\CreateFrais;
use App\Models\Frais;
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

class FraisResource extends ResourceSuperAdmin
{
    protected static ?string $model = Frais::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = "frais";

    protected static ?string $pluralModelLabel = "frais";

    protected static ?string $navigationLabel = "Frais";

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
                Select::make('annee_academique_id')->label('Année académique')->relationship('anneeAcademique', 'libelle', fn ($query) => $query->where('cloturee', false))->required(),
                Select::make('auditoire_id')->label('Auditoire')->relationship('auditoire', 'intitule')->getOptionLabelFromRecordUsing(fn ($record) => $record->libelle_complet)->required()->searchable()->preload(),
                TextInput::make('libelle')->label('Libellé')->default('Frais académiques')->required(),
                TextInput::make('montant_total')->label('Montant total')->numeric()->required()->minValue(0)->live(onBlur: true),
                Select::make('devise')->label('Devise')->options(fn () => \App\Models\Devise::pluck('code', 'code'))->default('USD')->required(),
                Repeater::make('tranches')->label('Tranches')->relationship('tranches')->columnSpanFull()
                    ->schema([
                        TextInput::make('numero')->label('N°')->numeric()->required(),
                        TextInput::make('libelle')->label('Libellé'),
                        TextInput::make('montant')->label('Montant')->numeric()->required()->minValue(0),
                        DatePicker::make('date_limite')->label('Date limite'),
                    ])->columns(4)
                    ->rules([fn (Get $get) => function (string $attribute, $value, $fail) use ($get) {
                        $somme = round(collect($value ?? [])->sum(fn ($t) => (float) ($t['montant'] ?? 0)) * 100);
                        if ($somme !== round((float) $get('montant_total') * 100)) {
                            $fail('Le total des tranches doit être égal au montant total des frais.');
                        }
                    }]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('anneeAcademique.libelle')->label('Année')->sortable(),
                TextColumn::make('auditoire.intitule')->label('Auditoire')->searchable(),
                TextColumn::make('auditoire.faculte.sigle')->label('Faculté'),
                TextColumn::make('libelle')->label('Libellé'),
                TextColumn::make('montant_total')->label('Total')->numeric(2),
                TextColumn::make('devise')->label('Devise'),
                TextColumn::make('tranches_count')->label('Tranches')->counts('tranches'),
            ])
            ->recordActions([EditAction::make()->label('Modifier')]);
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        // Année clôturée : les montants d'origine sont conservés.
        return ! $record->anneeAcademique?->cloturee;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFrais::route('/'),
            'create' => CreateFrais::route('/create'),
            'edit' => EditFrais::route('/{record}/edit'),
        ];
    }
}
