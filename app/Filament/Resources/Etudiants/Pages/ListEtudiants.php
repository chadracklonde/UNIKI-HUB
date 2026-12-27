<?php

namespace App\Filament\Resources\Etudiants\Pages;

use App\Filament\Resources\Etudiants\EtudiantResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEtudiants extends ListRecords
{
    protected static string $resource = EtudiantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // L'import Excel est ajouté à l'étape suivante.
            CreateAction::make()->label('Ajouter un étudiant'),
        ];
    }
}
