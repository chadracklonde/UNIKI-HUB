<?php

namespace App\Filament\Resources;

use Filament\Resources\Resource;

/** Base des écrans de paramétrage (M0) : réservés au super administrateur. */
abstract class ResourceSuperAdmin extends Resource
{
    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }
}
