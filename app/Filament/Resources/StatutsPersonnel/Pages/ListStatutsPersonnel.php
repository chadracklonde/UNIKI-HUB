<?php

namespace App\Filament\Resources\StatutsPersonnel\Pages;

use App\Filament\Resources\StatutsPersonnel\StatutPersonnelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStatutsPersonnel extends ListRecords
{
    protected static string $resource = StatutPersonnelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter')];
    }
}
