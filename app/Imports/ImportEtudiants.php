<?php

namespace App\Imports;

use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Support\Matricule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Import en masse des étudiants (liste existante). Une ligne = un étudiant + son inscription
 * pour l'année choisie. Les doublons sont ignorés (jamais écrasés) et signalés ; les lignes
 * en erreur sont listées avec leur numéro, sans bloquer les autres.
 *
 * Colonnes attendues (première ligne) : matricule (facultatif si un format est défini),
 * nom, postnom, prenom, sexe (M ou F), date_naissance, lieu_naissance, province_origine,
 * telephone, email, faculte (sigle ou nom), departement (facultatif), auditoire (intitulé ou niveau).
 */
class ImportEtudiants implements ToCollection, WithHeadingRow
{
    public int $crees = 0;

    /** @var array<int, string> lignes ignorées : numéro de ligne => motif */
    public array $doublons = [];

    /** @var array<int, string> lignes refusées : numéro de ligne => motif */
    public array $erreurs = [];

    public function __construct(private AnneeAcademique $annee) {}

    public function collection(Collection $rows): void
    {
        $this->traiter($rows->map(fn ($r) => $r->toArray())->all());
    }

    /** @param array<int, array<string, mixed>> $lignes (ligne 1 = en-têtes, donc les données commencent à 2) */
    public function traiter(array $lignes): self
    {
        $vusDansLeFichier = [];

        foreach ($lignes as $index => $ligne) {
            $numero = $index + 2;
            $d = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $ligne);

            if (collect($d)->filter(fn ($v) => filled($v))->isEmpty()) {
                continue; // ligne vide
            }

            try {
                $this->ligne($numero, $d, $vusDansLeFichier);
            } catch (Throwable $e) {
                $this->erreurs[$numero] = $e instanceof \DomainException ? $e->getMessage() : 'Erreur inattendue : '.$e->getMessage();
            }
        }

        return $this;
    }

    private function ligne(int $numero, array $d, array &$vus): void
    {
        if (blank($d['nom'] ?? null)) {
            throw new \DomainException('Nom manquant.');
        }

        $sexe = strtoupper((string) ($d['sexe'] ?? ''));
        $sexe = ['MASCULIN' => 'M', 'FEMININ' => 'F', 'FÉMININ' => 'F'][$sexe] ?? $sexe;
        if (! in_array($sexe, ['M', 'F'], true)) {
            throw new \DomainException('Sexe invalide (M ou F attendu).');
        }

        $naissance = $this->date($d['date_naissance'] ?? null);
        $auditoire = $this->auditoire($d);

        // Doublons : même matricule, ou même identité (nom, postnom, prénom, date de naissance).
        $matricule = $d['matricule'] ?? null;
        if (filled($matricule) && Etudiant::withTrashed()->where('matricule', $matricule)->exists()) {
            $this->doublons[$numero] = "Matricule {$matricule} déjà existant.";

            return;
        }
        $cle = Str::lower(Str::ascii(trim(($d['nom'] ?? '').'|'.($d['postnom'] ?? '').'|'.($d['prenom'] ?? '').'|'.($naissance?->toDateString() ?? '')))); 
        if ($naissance) {
            $existe = Etudiant::withTrashed()->where('nom', $d['nom'])->where('postnom', $d['postnom'] ?? null)
                ->where('prenom', $d['prenom'] ?? null)->whereDate('date_naissance', $naissance)->exists();
            if ($existe || isset($vus[$cle])) {
                $this->doublons[$numero] = 'Même identité (nom, postnom, prénom, date de naissance) déjà présente.';

                return;
            }
        }
        if (filled($matricule) && isset($vus['m:'.$matricule])) {
            $this->doublons[$numero] = "Matricule {$matricule} en double dans le fichier.";

            return;
        }

        DB::transaction(function () use ($d, $sexe, $naissance, $auditoire, $matricule, $cle) {
            $matricule = filled($matricule)
                ? $matricule
                : Matricule::generer($auditoire->faculte->sigle, (int) $this->annee->debut->format('Y'));

            if (blank($matricule)) {
                throw new \DomainException("Matricule manquant et aucun format de matricule défini dans les réglages.");
            }

            $etudiant = Etudiant::create([
                'matricule' => $matricule,
                'nom' => $d['nom'],
                'postnom' => $d['postnom'] ?? null,
                'prenom' => $d['prenom'] ?? null,
                'sexe' => $sexe,
                'date_naissance' => $naissance,
                'lieu_naissance' => $d['lieu_naissance'] ?? null,
                'province_origine' => $d['province_origine'] ?? null,
                'telephone' => $d['telephone'] ?? null,
                'email' => $d['email'] ?? null,
                'statut' => 'inscrit',
            ]);
            $etudiant->inscriptions()->create([
                'annee_academique_id' => $this->annee->id,
                'auditoire_id' => $auditoire->id,
                'statut' => 'inscrit',
                'date_inscription' => now()->toDateString(),
            ]);
        });

        $vus[$cle] = true;
        if (filled($matricule)) {
            $vus['m:'.$matricule] = true;
        }
        $this->crees++;
    }

    private function auditoire(array $d): Auditoire
    {
        $nomFaculte = $d['faculte'] ?? null;
        if (blank($nomFaculte)) {
            throw new \DomainException('Faculté manquante.');
        }
        $faculte = Faculte::whereRaw('lower(sigle) = ?', [Str::lower($nomFaculte)])
            ->orWhereRaw('lower(nom) = ?', [Str::lower($nomFaculte)])->first();
        if (! $faculte) {
            throw new \DomainException("Faculté « {$nomFaculte} » introuvable.");
        }

        $departementId = null;
        if (filled($d['departement'] ?? null)) {
            $dep = Departement::where('faculte_id', $faculte->id)->whereRaw('lower(nom) = ?', [Str::lower($d['departement'])])->first();
            if (! $dep) {
                throw new \DomainException("Département « {$d['departement']} » introuvable dans la faculté {$faculte->sigle}.");
            }
            $departementId = $dep->id;
        }

        $nomAuditoire = $d['auditoire'] ?? null;
        if (blank($nomAuditoire)) {
            throw new \DomainException('Auditoire manquant.');
        }

        $candidats = Auditoire::where('faculte_id', $faculte->id)
            ->where(fn ($q) => $q->whereRaw('lower(intitule) = ?', [Str::lower($nomAuditoire)])->orWhereRaw('lower(niveau) = ?', [Str::lower($nomAuditoire)]))
            ->when($departementId, fn ($q) => $q->where(fn ($x) => $x->where('departement_id', $departementId)->orWhereNull('departement_id')))
            ->when(! $departementId, fn ($q) => $q->whereNull('departement_id'))
            ->get();

        if ($candidats->isEmpty() && ! $departementId
            && Auditoire::where('faculte_id', $faculte->id)->whereNotNull('departement_id')
                ->where(fn ($q) => $q->whereRaw('lower(intitule) = ?', [Str::lower($nomAuditoire)])->orWhereRaw('lower(niveau) = ?', [Str::lower($nomAuditoire)]))->exists()) {
            throw new \DomainException("Auditoire « {$nomAuditoire} » rattaché à un département : préciser le département.");
        }
        if ($candidats->isEmpty()) {
            throw new \DomainException("Auditoire « {$nomAuditoire} » introuvable pour cette faculté".($departementId ? ' et ce département' : '').'.');
        }
        if ($candidats->count() > 1) {
            throw new \DomainException("Auditoire « {$nomAuditoire} » ambigu : préciser le département.");
        }

        return $candidats->first()->load('faculte');
    }

    private function date(mixed $valeur): ?Carbon
    {
        if (blank($valeur)) {
            return null;
        }
        if (is_numeric($valeur)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $valeur));
        }
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, (string) $valeur);
                if ($date && $date->format($format) === (string) $valeur) {
                    return $date;
                }
            } catch (Throwable) {
            }
        }

        throw new \DomainException("Date de naissance « {$valeur} » invalide (JJ/MM/AAAA attendu).");
    }
}
