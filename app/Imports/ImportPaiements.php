<?php

namespace App\Imports;

use App\Models\Devise;
use App\Models\ImportBanque;
use App\Models\Paiement;
use App\Services\Rapprochement;
use App\Support\LectureCellules;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Throwable;

/**
 * Import des paiements transmis par l'institution financière (F3.2).
 *
 * Le format réel du fichier de la banque n'est pas connu (à confirmer) : colonnes documentées dans
 * docs/import-paiements.md → matricule, reference_recu, montant, devise, date_paiement, reference_banque.
 * Doublons détectés par reference_banque (jamais d'écrasement). Chaque paiement valide est créé puis rapproché ;
 * un paiement dont l'étudiant est introuvable est créé quand même, en écart. Les lignes en erreur sont listées
 * avec leur numéro sans bloquer les autres.
 */
class ImportPaiements implements ToCollection, WithHeadingRow
{
    public int $crees = 0;
    public int $rapproches = 0;
    public int $ecarts = 0;

    /** @var array<int, string> lignes ignorées : numéro de ligne => motif */
    public array $doublons = [];

    /** @var array<int, string> lignes refusées : numéro de ligne => motif */
    public array $erreurs = [];

    public function __construct(private ?ImportBanque $import = null, private ?Rapprochement $rapprochement = null)
    {
        $this->rapprochement ??= app(Rapprochement::class);
    }

    public function collection(Collection $rows): void
    {
        $this->traiter($rows->map(fn ($r) => $r->toArray())->all());
    }

    /** @param array<int, array<string, mixed>> $lignes (ligne 1 = en-têtes, donc les données commencent à 2) */
    public function traiter(array $lignes): self
    {
        $vues = [];

        foreach ($lignes as $index => $ligne) {
            $numero = $index + 2;
            $d = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $ligne);
            if (collect($d)->filter(fn ($v) => filled($v))->isEmpty()) {
                continue;
            }

            try {
                $this->ligne($numero, $d, $vues);
            } catch (Throwable $e) {
                $this->erreurs[$numero] = $e instanceof \DomainException ? $e->getMessage() : 'Erreur inattendue : '.$e->getMessage();
            }
        }

        return $this;
    }

    public function total(): int
    {
        return $this->crees + count($this->doublons) + count($this->erreurs);
    }

    /** Une ligne par doublon ou erreur, pour le rapport conservé avec l'import. */
    public function rapport(): string
    {
        return collect($this->erreurs)->map(fn ($m, $n) => "Ligne {$n} (erreur) : {$m}")
            ->merge(collect($this->doublons)->map(fn ($m, $n) => "Ligne {$n} (ignorée) : {$m}"))
            ->implode("\n");
    }

    private function ligne(int $numero, array $d, array &$vues): void
    {
        $montant = LectureCellules::montant($d['montant'] ?? null);
        $date = LectureCellules::date($d['date_paiement'] ?? $d['date'] ?? null, 'Date de paiement');

        $devise = strtoupper((string) ($d['devise'] ?? ''));
        if ($devise === '' || ! Devise::where('code', $devise)->where('actif', true)->exists()) {
            throw new \DomainException('Devise « '.($d['devise'] ?? '').' » inconnue ou inactive (devises du paramétrage uniquement).');
        }

        $referenceBanque = (string) ($d['reference_banque'] ?? '');
        if ($referenceBanque === '') {
            throw new \DomainException('Référence banque manquante (nécessaire pour détecter les doublons).');
        }
        if (isset($vues[$referenceBanque])) {
            $this->doublons[$numero] = "Référence banque {$referenceBanque} en double dans le fichier (ligne {$vues[$referenceBanque]}).";

            return;
        }
        if (Paiement::where('reference_banque', $referenceBanque)->exists()) {
            $this->doublons[$numero] = "Référence banque {$referenceBanque} déjà importée.";
            $vues[$referenceBanque] = $numero;

            return;
        }

        $origine = filled($d['matricule'] ?? null) ? (string) $d['matricule'] : (filled($d['reference_recu'] ?? null) ? (string) $d['reference_recu'] : null);

        $paiement = Paiement::create([
            'montant' => $montant,
            'devise' => $devise,
            'date_paiement' => $date,
            'reference_banque' => $referenceBanque,
            'reference_origine' => $origine,
            'source' => 'import_banque',
            'statut_rapprochement' => 'non_rapproche',
            'imports_banque_id' => $this->import?->id,
        ]);
        $vues[$referenceBanque] = $numero;

        $this->rapprochement->traiter($paiement);
        $this->crees++;
        $paiement->statut_rapprochement === 'rapproche' ? $this->rapproches++ : $this->ecarts++;
    }
}
