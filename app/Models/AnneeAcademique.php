<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

class AnneeAcademique extends Model
{
    use Journalise;

    protected $table = 'annees_academiques';
    protected $fillable = ['libelle', 'debut', 'fin', 'en_cours', 'cloturee'];
    protected $casts = ['debut' => 'date', 'fin' => 'date', 'en_cours' => 'boolean', 'cloturee' => 'boolean'];

    protected static function booted(): void
    {
        // Une seule année en cours à la fois.
        static::saved(function (self $annee) {
            if ($annee->en_cours) {
                static::where('id', '!=', $annee->id)->where('en_cours', true)->update(['en_cours' => false]);
            }
        });
    }
}
