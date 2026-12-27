<?php

namespace App\Filament\Resources\Etudiants\Pages;

use App\Filament\Resources\Etudiants\EtudiantResource;
use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Etudiant;
use App\Support\Matricule;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateEtudiant extends CreateRecord
{
    protected static string $resource = EtudiantResource::class;

    /** Crée la fiche et sa première inscription ensemble (tout ou rien). */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $anneeId = $data['annee_academique_id'];
            $auditoireId = $data['auditoire_id'];
            unset($data['annee_academique_id'], $data['auditoire_id']);

            if (blank($data['matricule'] ?? null)) {
                $auditoire = Auditoire::with('faculte')->findOrFail($auditoireId);
                $annee = AnneeAcademique::findOrFail($anneeId);
                $data['matricule'] = Matricule::generer($auditoire->faculte->sigle, (int) $annee->debut->format('Y'));
            }

            $etudiant = Etudiant::create($data);
            $etudiant->inscriptions()->create([
                'annee_academique_id' => $anneeId,
                'auditoire_id' => $auditoireId,
                'statut' => $etudiant->statut,
                'date_inscription' => now()->toDateString(),
            ]);

            return $etudiant;
        });
    }
}
