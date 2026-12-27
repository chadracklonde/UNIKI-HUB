<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriePersonnel extends Model
{
    use Journalise;

    public const GROUPES = ['scientifique' => 'Scientifique', 'administratif' => 'Administratif'];

    protected $table = 'categories_personnel';
    protected $fillable = ['libelle', 'prefixe_matricule', 'groupe', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];

    public function personnels(): HasMany { return $this->hasMany(Personnel::class); }
}
