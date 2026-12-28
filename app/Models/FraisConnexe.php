<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\VerrouilleParAnnee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Frais ponctuels, obligatoires pour les étudiants concernés. Il se règle par FACULTÉ et DÉPARTEMENT (celui de l'auditoire de
 * l'étudiant) ; un critère vide veut dire « tous ». La colonne `auditoire_id` est conservée : l'écran ne permet plus d'en
 * saisir, mais une valeur déjà enregistrée sur un ancien frais continue d'être respectée dans le calcul (aucun montant passé ne bouge).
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

    /** Frais connexes de l'année qui concernent l'auditoire (faculté et département vides ou égaux ; auditoire hérité vide ou égal). */
    public function scopeApplicablesA(\Illuminate\Database\Eloquent\Builder $query, int $anneeId, Auditoire $auditoire): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('annee_academique_id', $anneeId)
            ->where(fn ($q) => $q->whereNull('faculte_id')->orWhere('faculte_id', $auditoire->faculte_id))
            ->where(fn ($q) => $q->whereNull('departement_id')->when($auditoire->departement_id, fn ($q) => $q->orWhere('departement_id', $auditoire->departement_id)))
            ->where(fn ($q) => $q->whereNull('auditoire_id')->orWhere('auditoire_id', $auditoire->id));
    }

    public function anneeAcademiqueLiee(): ?AnneeAcademique { return $this->anneeAcademique; }
}
