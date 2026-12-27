<?php

namespace App\Filament\Resources\Facultes\Pages;

use App\Filament\Resources\Facultes\FaculteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFacultes extends ListRecords
{
    protected static string $resource = FaculteResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter')];
    }
}
