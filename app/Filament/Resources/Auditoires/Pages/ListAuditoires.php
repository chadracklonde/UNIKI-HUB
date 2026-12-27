<?php

namespace App\Filament\Resources\Auditoires\Pages;

use App\Filament\Resources\Auditoires\AuditoireResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAuditoires extends ListRecords
{
    protected static string $resource = AuditoireResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajouter')];
    }
}
