<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    use Journalise;

    protected $table = 'promotions';
    protected $fillable = ['libelle', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];
}
