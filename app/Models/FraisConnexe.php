<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\VerrouilleParAnnee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Frais ponctuels, obligatoires pour les étudiants concernés. Il s'applique quand chaque critère renseigné correspond :
 * faculté, département (celui de l'auditoire de l'étudiant) et auditoire ; un critère vide veut dire « tous ».
 */
class FraisConnexe extends Model
{
    use Journalise, VerrouilleParAnnee;

    protected $table = 'frais_connexes';
    protected $fillable = ['annee_academique_id', 'faculte_id', 'departement_id', 'auditoire_id', 'libelle', 'montant', 'devise'];
    protected $casts = ['montant' => 'decimal:2'];

    public function anneeAcademique(): BelongsTo { return $this->belongsTo(AnneeAcademique::class); }
    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
    public function departement(): BelongsTo { return $this->belongsTo(Departement::class); }
    public function auditoire(): BelongsTo { return $this->belongsTo(Auditoire::class); }

    protected static function booted(): void
    {
        static::saving(function (FraisConnexe $c) {
            if ($c->faculte_id && $c->departement_id && Departement::whereKey($c->departement_id)->value('faculte_id') !== (int) $c->faculte_id) {
                throw new \InvalidArgumentException('Ce département n\'appartient pas à la faculté choisie.');
            }
        });
    }

    /** Frais connexes de l'année qui concernent l'auditoire (faculté, département et auditoire vides ou égaux). */
    public function scopeApplicablesA(\Illuminate\Database\Eloquent\Builder $query, int $anneeId, Auditoire $auditoire): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('annee_academique_id', $anneeId)
            ->where(fn ($q) => $q->whereNull('faculte_id')->orWhere('faculte_id', $auditoire->faculte_id))
            ->where(fn ($q) => $q->whereNull('departement_id')->when($auditoire->departement_id, fn ($q) => $q->orWhere('departement_id', $auditoire->departement_id)))
            ->where(fn ($q) => $q->whereNull('auditoire_id')->orWhere('auditoire_id', $auditoire->id));
    }

    public function anneeAcademiqueLiee(): ?AnneeAcademique { return $this->anneeAcademique; }
}
