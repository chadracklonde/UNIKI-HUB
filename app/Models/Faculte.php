<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Faculte extends Model
{
    use Journalise;

    protected $table = 'facultes';
    protected $fillable = ['nom', 'sigle', 'actif'];
    protected $casts = ['actif' => 'boolean'];

    public function departements(): HasMany { return $this->hasMany(Departement::class); }
    public function auditoires(): HasMany { return $this->hasMany(Auditoire::class); }
}
