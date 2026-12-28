<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\SansSuppression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Reçu déposé par un étudiant (dépôt : M4) ; le fichier vit sur le disque privé, jamais dans public/. */
class Recu extends Model
{
    use Journalise, SansSuppression;

    public const STATUTS = ['en_attente' => 'En attente', 'valide' => 'Validé', 'rejete' => 'Rejeté'];

    /** Disque et dossier privés des reçus. */
    public const DISQUE = 'local';
    public const DOSSIER = 'recus';

    protected $table = 'recus';
    protected $attributes = ['statut' => 'en_attente'];
    protected $fillable = [
        'paiement_id', 'etudiant_id', 'reference', 'montant_declare', 'devise_declaree', 'date_recu', 'tranche_id', 'frais_connexe_id',
        'fichier', 'empreinte', 'statut', 'motif_rejet', 'valide_par', 'valide_le',
    ];
    protected $casts = ['valide_le' => 'datetime', 'date_recu' => 'date', 'montant_declare' => 'decimal:2'];

    public function paiement(): BelongsTo { return $this->belongsTo(Paiement::class); }
    public function etudiant(): BelongsTo { return $this->belongsTo(Etudiant::class)->withTrashed(); }
    public function tranche(): BelongsTo { return $this->belongsTo(Tranche::class); }
    public function fraisConnexe(): BelongsTo { return $this->belongsTo(FraisConnexe::class); }
    public function validePar(): BelongsTo { return $this->belongsTo(User::class, 'valide_par'); }

    /** Reçu (non rejeté) auquel aucun paiement n'est rattaché : écart « reçu sans paiement ». */
    public function scopeSansPaiement(Builder $query): Builder
    {
        return $query->whereNull('paiement_id')->where('statut', '!=', 'rejete');
    }

    public function fichierExiste(): bool
    {
        return filled($this->fichier) && Storage::disk(self::DISQUE)->exists($this->fichier);
    }

    /** Service de contrôle et super administrateur ; l'étudiant seulement pour ses propres reçus. */
    public function peutEtreVuPar(?User $user): bool
    {
        if (! $user || ! $user->actif) {
            return false;
        }
        if ($user->hasAnyRole(['super_admin', 'controle_recus'])) {
            return true;
        }

        return $user->hasRole('etudiant') && $this->etudiant()->where('user_id', $user->id)->exists();
    }
}
