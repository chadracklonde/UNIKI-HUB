<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Personnel extends Model
{
    use Journalise, SoftDeletes;

    public const SEXES = ['M' => 'Masculin', 'F' => 'Féminin'];

    public const MESSAGE_RATTACHEMENT = 'Rattachement manquant : indiquer au moins un service ou une faculté.';

    protected $table = 'personnels';

    protected $fillable = [
        'matricule', 'nom', 'postnom', 'prenom', 'sexe', 'date_naissance', 'telephone', 'email',
        'categorie_personnel_id', 'grade', 'fonction', 'statut_personnel_id', 'date_entree',
        'service_id', 'faculte_id', 'user_id',
    ];

    protected $casts = ['date_naissance' => 'date', 'date_entree' => 'date'];

    public function categorie(): BelongsTo { return $this->belongsTo(CategoriePersonnel::class, 'categorie_personnel_id'); }
    public function statut(): BelongsTo { return $this->belongsTo(StatutPersonnel::class, 'statut_personnel_id'); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function faculte(): BelongsTo { return $this->belongsTo(Faculte::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** Règle de rattachement (saisie manuelle et import) : au moins un service ou une faculté. */
    public static function aUnRattachement(mixed $serviceId, mixed $faculteId): bool
    {
        return filled($serviceId) || filled($faculteId);
    }

    public function getNomCompletAttribute(): string
    {
        return trim("{$this->nom} {$this->postnom} {$this->prenom}");
    }

    /** Personnel d'un groupe (scientifique, administratif…), d'après la catégorie : suit toute catégorie ajoutée. */
    public function scopeDuGroupe(Builder $query, string $groupe): Builder
    {
        return $query->whereHas('categorie', fn ($c) => $c->where('groupe', $groupe));
    }

    /** Effectifs par groupe, calculés depuis les catégories de la base (pour M5). Retourne [groupe => effectif]. */
    public static function effectifsParGroupe(): Collection
    {
        return CategoriePersonnel::query()
            ->leftJoin('personnels', fn ($j) => $j->on('personnels.categorie_personnel_id', '=', 'categories_personnel.id')->whereNull('personnels.deleted_at'))
            ->groupBy('categories_personnel.groupe')
            ->selectRaw('categories_personnel.groupe as groupe, count(personnels.id) as effectif')
            ->pluck('effectif', 'groupe')
            ->map(fn ($n) => (int) $n);
    }

    /** Effectifs par catégorie : [libellé => effectif], toutes les catégories de la base y figurent. */
    public static function effectifsParCategorie(): Collection
    {
        return CategoriePersonnel::query()->withCount('personnels')->orderBy('ordre')->orderBy('libelle')
            ->get()->pluck('personnels_count', 'libelle');
    }
}
