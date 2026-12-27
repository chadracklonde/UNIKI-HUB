<?php

namespace App\Models;

use App\Models\Concerns\Journalise;
use App\Models\Concerns\SansSuppression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBanque extends Model
{
    use Journalise, SansSuppression;

    protected $table = 'imports_banque';
    protected $fillable = ['fichier', 'importe_par', 'importe_le', 'lignes_total', 'lignes_rapprochees', 'lignes_en_ecart', 'lignes_doublons', 'lignes_erreurs', 'rapport'];
    protected $casts = ['importe_le' => 'datetime'];

    public function auteur(): BelongsTo { return $this->belongsTo(User::class, 'importe_par'); }
    public function paiements(): HasMany { return $this->hasMany(Paiement::class, 'imports_banque_id'); }
}
