<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Promotion extends Model
{
    use Journalise;

    protected $table = 'promotions';
    protected $fillable = ['auditoire_id', 'libelle', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];

    public function auditoire(): BelongsTo { return $this->belongsTo(Auditoire::class); }
}
