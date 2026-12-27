<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

class Devise extends Model
{
    use Journalise;

    protected $table = 'devises';
    protected $fillable = ['code', 'nom', 'symbole', 'reference', 'actif'];
    protected $casts = ['reference' => 'boolean', 'actif' => 'boolean'];
}
