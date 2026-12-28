<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\AnneeAcademique;
use App\Services\TableauDeBord;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** Commun aux widgets du tableau de bord : année choisie sur la page, accès réservé (comité, super administrateur). */
trait LitLeTableauDeBord
{
    use InteractsWithPageFilters;

    public static function canView(): bool
    {
        return auth()->user()?->peutVoirLeTableauDeBord() ?? false;
    }

    protected function service(): TableauDeBord
    {
        return app(TableauDeBord::class);
    }

    protected function annee(): ?AnneeAcademique
    {
        $id = $this->pageFilters['annee'] ?? null;

        return ($id ? AnneeAcademique::find($id) : null) ?? $this->service()->anneeParDefaut();
    }
}
