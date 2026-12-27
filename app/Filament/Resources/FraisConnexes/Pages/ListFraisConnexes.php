<?php

namespace App\Filament\Resources\FraisConnexes\Pages;

use App\Filament\Resources\FraisConnexes\FraisConnexeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFraisConnexes extends ListRecords
{
    protected static string $resource = FraisConnexeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter')];
    }
}
