<?php

namespace App\Filament\Resources\TauxChanges\Pages;

use App\Filament\Resources\TauxChanges\TauxChangeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTauxChanges extends ListRecords
{
    protected static string $resource = TauxChangeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter')];
    }
}
