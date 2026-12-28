<?php

namespace App\Filament\Resources;

use Filament\Resources\Resource;

/** Base des écrans de paramétrage (M0) : réservés aux administrateurs (super administrateur et Service Numérique). */
abstract class ResourceSuperAdmin extends Resource
{
    public static function canAccess(): bool
    {
        return auth()->user()?->estAdministrateur() ?? false;
    }
}
