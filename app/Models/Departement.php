<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Departement extends Model
{
    use Journalise;

    protected $table = 'departements';
    protected $fillable = ['faculte_id', 'nom', 'actif'];
    protected $casts = ['actif' => 'boolean'];

    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
}
