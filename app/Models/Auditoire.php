<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Auditoire extends Model
{
    use Journalise;

    protected $table = 'auditoires';
    protected $fillable = ['faculte_id', 'departement_id', 'intitule', 'niveau', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];

    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
    public function departement(): BelongsTo { return $this->belongsTo(Departement::class); }
}
