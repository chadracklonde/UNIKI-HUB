<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Etudiant extends Model
{
    use Journalise, SoftDeletes;

    public const STATUTS = [
        'inscrit' => 'Inscrit',
        'non_reinscrit' => 'Non réinscrit',
        'abandon' => 'Abandon',
        'diplome' => 'Diplômé',
    ];

    public const SEXES = ['M' => 'Masculin', 'F' => 'Féminin'];

    protected $table = 'etudiants';

    protected $fillable = [
        'matricule', 'nom', 'postnom', 'prenom', 'sexe', 'date_naissance', 'lieu_naissance',
        'province_origine', 'telephone', 'email', 'photo', 'statut', 'user_id',
    ];

    protected $casts = ['date_naissance' => 'date'];

    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class)->recentesDAbord();
    }

    /** Dernière inscription (année académique la plus récente, selon sa date de début). */
    public function derniereInscription(): HasOne
    {
        return $this->hasOne(Inscription::class)->recentesDAbord();
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class)->orderByDesc('date_paiement')->orderByDesc('id');
    }

    public function recus(): HasMany
    {
        return $this->hasMany(Recu::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getNomCompletAttribute(): string
    {
        return trim("{$this->nom} {$this->postnom} {$this->prenom}");
    }
}
