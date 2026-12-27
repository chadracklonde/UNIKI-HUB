<?php

namespace App\Filament\Resources\ImportsBanque;

use App\Filament\Resources\ImportsBanque\Pages\ListImportsBanque;
use App\Filament\Resources\ResourceFinances;
use App\Models\ImportBanque;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Historique des imports de paiements de la banque (lecture seule ; l'import se lance depuis la liste). */
class ImportBanqueResource extends ResourceFinances
{
    protected static ?string $model = ImportBanque::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $modelLabel = 'import bancaire';

    protected static ?string $pluralModelLabel = 'imports bancaires';

    protected static ?string $navigationLabel = 'Import bancaire';

    protected static string|\UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'imports-banque';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('importe_le')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('fichier')->label('Fichier')->searchable(),
                TextColumn::make('auteur.name')->label('Importé par')->placeholder('—'),
                TextColumn::make('lignes_total')->label('Lignes'),
                TextColumn::make('lignes_rapprochees')->label('Rapprochées')->color('success'),
                TextColumn::make('lignes_en_ecart')->label('En écart')->color('danger'),
                TextColumn::make('lignes_doublons')->label('Doublons'),
                TextColumn::make('lignes_erreurs')->label('Erreurs'),
            ])
            ->recordActions([
                Action::make('rapport')->label('Rapport')->icon('heroicon-o-document-text')
                    ->modalHeading("Rapport de l'import")->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
                    ->modalContent(fn (ImportBanque $record) => view('filament.rapport-import', ['import' => $record])),
            ])
            ->defaultSort('importe_le', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListImportsBanque::route('/')];
    }
}
