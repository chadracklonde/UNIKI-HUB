<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\SansSuppression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Paiement extends Model
{
    use Journalise, SansSuppression;

    public const SOURCES = ['import_banque' => 'Import bancaire', 'saisie' => 'Saisie manuelle'];

    public const STATUTS = ['rapproche' => 'Rapproché', 'non_rapproche' => 'Non rapproché', 'ecart' => 'Écart'];

    public const TYPES_ECART = [
        'sans_etudiant' => 'Paiement sans étudiant',
        'sans_inscription' => 'Étudiant sans inscription',
        'taux_manquant' => 'Taux de change manquant',
        'montant_inattendu' => 'Montant inattendu',
    ];

    protected $table = 'paiements';
    protected $attributes = ['source' => 'saisie', 'statut_rapprochement' => 'non_rapproche'];

    protected $fillable = [
        'etudiant_id', 'annee_academique_id', 'frais_id', 'tranche_id', 'frais_connexe_id', 'montant', 'devise',
        'date_paiement', 'reference_banque', 'reference_origine', 'source', 'statut_rapprochement', 'type_ecart',
        'motif_ecart', 'imports_banque_id', 'rapproche_par', 'rapproche_le', 'annule_le', 'motif_annulation',
    ];

    protected $casts = ['montant' => 'decimal:2', 'date_paiement' => 'date', 'rapproche_le' => 'datetime', 'annule_le' => 'datetime'];

    public function etudiant(): BelongsTo { return $this->belongsTo(Etudiant::class)->withTrashed(); }
    public function anneeAcademique(): BelongsTo { return $this->belongsTo(AnneeAcademique::class); }
    public function fraisConnexe(): BelongsTo { return $this->belongsTo(FraisConnexe::class); }
    public function importBanque(): BelongsTo { return $this->belongsTo(ImportBanque::class, 'imports_banque_id'); }
    public function recus(): HasMany { return $this->hasMany(Recu::class); }

    public function estAnnule(): bool { return $this->annule_le !== null; }

    /** Paiements pris en compte dans le reste à payer : rapprochés et non annulés. */
    public function scopeComptabilises(Builder $query): Builder
    {
        return $query->where('statut_rapprochement', 'rapproche')->whereNull('annule_le');
    }

    public function scopeEnEcart(Builder $query): Builder
    {
        return $query->where('statut_rapprochement', 'ecart')->whereNull('annule_le');
    }
}
