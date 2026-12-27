<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inscription extends Model
{
    use Journalise;

    protected $table = 'inscriptions';
    protected $fillable = ['etudiant_id', 'annee_academique_id', 'auditoire_id', 'statut', 'date_inscription'];
    protected $casts = ['date_inscription' => 'date'];

    public function etudiant(): BelongsTo { return $this->belongsTo(Etudiant::class); }
    public function anneeAcademique(): BelongsTo { return $this->belongsTo(AnneeAcademique::class); }
    public function auditoire(): BelongsTo { return $this->belongsTo(Auditoire::class); }

    /** Classe par date de début de l'année académique, pas par ordre de saisie. */
    public function scopeRecentesDAbord(Builder $query): Builder
    {
        return $query->orderByDesc(
            AnneeAcademique::select('debut')->whereColumn('annees_academiques.id', 'inscriptions.annee_academique_id')
        )->orderByDesc('inscriptions.id');
    }
}
