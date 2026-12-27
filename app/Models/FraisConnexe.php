<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\VerrouilleParAnnee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Frais ponctuels, obligatoires pour les étudiants concernés (faculté ou auditoire, ou tous si vides). */
class FraisConnexe extends Model
{
    use Journalise, VerrouilleParAnnee;

    protected $table = 'frais_connexes';
    protected $fillable = ['annee_academique_id', 'faculte_id', 'auditoire_id', 'libelle', 'montant', 'devise'];
    protected $casts = ['montant' => 'decimal:2'];

    public function anneeAcademique(): BelongsTo { return $this->belongsTo(AnneeAcademique::class); }
    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
    public function auditoire(): BelongsTo { return $this->belongsTo(Auditoire::class); }

    public function anneeAcademiqueLiee(): ?AnneeAcademique { return $this->anneeAcademique; }
}
