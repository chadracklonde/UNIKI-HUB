<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\VerrouilleParAnnee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tranche extends Model
{
    use Journalise, VerrouilleParAnnee;

    protected $table = 'tranches';
    protected $fillable = ['frais_id', 'numero', 'libelle', 'montant', 'date_limite'];
    protected $casts = ['montant' => 'decimal:2', 'date_limite' => 'date'];

    public function frais(): BelongsTo { return $this->belongsTo(Frais::class); }

    public function anneeAcademiqueLiee(): ?AnneeAcademique { return $this->frais?->anneeAcademique; }
}
