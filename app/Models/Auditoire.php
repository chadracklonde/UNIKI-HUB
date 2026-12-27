<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Auditoire extends Model
{
    use Journalise;

    protected $table = 'auditoires';
    protected $fillable = ['faculte_id', 'departement_id', 'intitule', 'niveau', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];

    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
    public function departement(): BelongsTo { return $this->belongsTo(Departement::class); }
    public function promotions(): HasMany { return $this->hasMany(Promotion::class); }
}
