<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/** Statut du personnel, défini par le super administrateur (aucune valeur figée dans le code). */
class StatutPersonnel extends Model
{
    use Journalise;

    protected $table = 'statuts_personnel';
    protected $fillable = ['libelle', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];
}
