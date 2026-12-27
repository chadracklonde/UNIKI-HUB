<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    use Journalise;

    protected $table = 'services';
    protected $fillable = ['nom', 'sigle', 'parent_id', 'actif'];
    protected $casts = ['actif' => 'boolean'];

    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
}
