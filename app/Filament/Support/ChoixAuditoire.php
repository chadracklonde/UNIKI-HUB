<?php

namespace App\Filament\Support;

use App\Models\Auditoire;
use App\Models\Departement;
use App\Models\Faculte;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Choix en cascade : faculté, puis département (si la faculté en a, jamais obligatoire),
 * puis auditoire. Seul l'auditoire est enregistré : faculté et département s'en déduisent.
 */
class ChoixAuditoire
{
    /** @return array<int, Select> */
    public static function champs(): array
    {
        return [
            Select::make('faculte_id')
                ->label('Faculté')
                ->options(fn () => Faculte::where('actif', true)->orderBy('nom')->pluck('nom', 'id'))
                ->afterStateHydrated(function (Select $component, $record) {
                    if ($record?->auditoire) {
                        $component->state($record->auditoire->faculte_id);
                    }
                })
                ->live()
                ->afterStateUpdated(function (Set $set) {
                    $set('departement_id', null);
                    $set('auditoire_id', null);
                })
                ->dehydrated(false)
                ->searchable()
                ->required(),

            Select::make('departement_id')
                ->label('Département (si applicable)')
                ->options(fn (Get $get) => Departement::where('actif', true)->where('faculte_id', $get('faculte_id'))->orderBy('nom')->pluck('nom', 'id'))
                ->afterStateHydrated(function (Select $component, $record) {
                    if ($record?->auditoire?->departement_id) {
                        $component->state($record->auditoire->departement_id);
                    }
                })
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('auditoire_id', null))
                ->dehydrated(false)
                ->visible(fn (Get $get) => filled($get('faculte_id')) && Departement::where('faculte_id', $get('faculte_id'))->where('actif', true)->exists())
                ->helperText('Laisser vide pour les auditoires rattachés directement à la faculté.'),

            Select::make('auditoire_id')
                ->label('Auditoire')
                ->options(fn (Get $get) => self::auditoires($get('faculte_id'), $get('departement_id')))
                ->required()
                ->searchable()
                ->disabled(fn (Get $get) => blank($get('faculte_id'))),
        ];
    }

    /**
     * Sans département : auditoires rattachés directement à la faculté.
     * Avec département : ceux de ce département et ceux rattachés directement à la faculté.
     *
     * @return array<int, string>
     */
    public static function auditoires(?int $faculteId, ?int $departementId): array
    {
        if (! $faculteId) {
            return [];
        }

        return Auditoire::where('actif', true)
            ->where('faculte_id', $faculteId)
            ->where(function ($q) use ($departementId) {
                $q->whereNull('departement_id');
                if ($departementId) {
                    $q->orWhere('departement_id', $departementId);
                }
            })
            ->orderBy('ordre')
            ->get()
            ->mapWithKeys(fn (Auditoire $a) => [$a->id => $a->intitule.($a->niveau ? " ({$a->niveau})" : '')])
            ->all();
    }
}
