<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/** Réglages libres du super administrateur (ex. format des matricules, valeur vide tant que non décidé). */
class Parametre extends Model
{
    use Journalise;

    protected $table = 'parametres';
    protected $fillable = ['cle', 'valeur', 'description'];

    public static function lire(string $cle, ?string $defaut = null): ?string
    {
        return static::where('cle', $cle)->value('valeur') ?? $defaut;
    }
}
