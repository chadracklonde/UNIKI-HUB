<?php

namespace App\Filament\Resources\CategoriesPersonnel\Pages;

use App\Filament\Resources\CategoriesPersonnel\CategoriePersonnelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCategoriesPersonnel extends ListRecords
{
    protected static string $resource = CategoriePersonnelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter')];
    }
}
