<?php

namespace App\Filament\Resources\Personnels\Pages;

use App\Filament\Resources\Personnels\PersonnelResource;
use App\Models\CategoriePersonnel;
use App\Support\MatriculePersonnel;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreatePersonnel extends CreateRecord
{
    protected static string $resource = PersonnelResource::class;

    /** Matricule laissé vide : généré d'après le format du super administrateur (préfixe de la catégorie). */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            if (blank($data['matricule'] ?? null)) {
                $annee = filled($data['date_entree'] ?? null) ? (int) substr((string) $data['date_entree'], 0, 4) : null;
                $data['matricule'] = MatriculePersonnel::generer(CategoriePersonnel::findOrFail($data['categorie_personnel_id']), $annee);
            }

            return static::getModel()::create($data);
        });
    }
}
