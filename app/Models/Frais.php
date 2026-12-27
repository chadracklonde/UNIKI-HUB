<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\VerrouilleParAnnee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Frais d'une année académique pour un auditoire. */
class Frais extends Model
{
    use Journalise, VerrouilleParAnnee;

    protected $table = 'frais';
    protected $fillable = ['annee_academique_id', 'auditoire_id', 'libelle', 'montant_total', 'devise'];
    protected $casts = ['montant_total' => 'decimal:2'];

    public function anneeAcademique(): BelongsTo { return $this->belongsTo(AnneeAcademique::class); }
    public function auditoire(): BelongsTo { return $this->belongsTo(Auditoire::class); }
    public function tranches(): HasMany { return $this->hasMany(Tranche::class)->orderBy('numero'); }

    public function anneeAcademiqueLiee(): ?AnneeAcademique { return $this->anneeAcademique; }

    /** Somme des tranches en centimes (évite les erreurs d'arrondi). */
    public function sommeTranchesCentimes(): int
    {
        return (int) round($this->tranches()->sum('montant') * 100);
    }

    /** Le total des tranches doit égaler le montant total. */
    public function tranchesSontCoherentes(): bool
    {
        return $this->sommeTranchesCentimes() === (int) round($this->montant_total * 100);
    }
}
