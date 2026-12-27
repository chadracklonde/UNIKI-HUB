<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class TauxChange extends Model
{
    use Journalise;

    protected $table = 'taux_change';
    protected $fillable = ['devise_source', 'devise_cible', 'taux', 'date_debut', 'date_fin'];
    protected $casts = ['taux' => 'decimal:4', 'date_debut' => 'date', 'date_fin' => 'date'];

    /** Taux en vigueur à une date donnée (un taux par période), ou null s'il n'y en a pas. */
    public static function pour(string $source, string $cible, CarbonInterface|string $date): ?string
    {
        return static::where('devise_source', $source)
            ->where('devise_cible', $cible)
            ->whereDate('date_debut', '<=', $date)
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhereDate('date_fin', '>=', $date))
            ->orderByDesc('date_debut')
            ->value('taux');
    }
}
