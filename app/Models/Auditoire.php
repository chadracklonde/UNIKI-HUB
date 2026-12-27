<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Auditoire extends Model
{
    use Journalise;

    protected $table = 'auditoires';
    protected $fillable = ['faculte_id', 'departement_id', 'intitule', 'niveau', 'ordre', 'actif'];
    protected $casts = ['actif' => 'boolean', 'ordre' => 'integer'];

    protected static function booted(): void
    {
        // Un auditoire rattaché à un département doit être dans la faculté de ce département.
        static::saving(function (self $auditoire) {
            if ($auditoire->departement_id && Departement::whereKey($auditoire->departement_id)->value('faculte_id') !== $auditoire->faculte_id) {
                throw new \InvalidArgumentException('Le département choisi n\'appartient pas à la faculté de cet auditoire.');
            }
        });
    }

    /** Ex. « DROIT – Licence 1 » ou « MED – Licence 3 (Chirurgie) ». */
    public function getLibelleCompletAttribute(): string
    {
        $dep = $this->departement ? " ({$this->departement->nom})" : '';

        return "{$this->faculte->sigle} – {$this->intitule}{$dep}";
    }

    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
    public function departement(): BelongsTo { return $this->belongsTo(Departement::class); }
    public function promotions(): HasMany { return $this->hasMany(Promotion::class); }
}
