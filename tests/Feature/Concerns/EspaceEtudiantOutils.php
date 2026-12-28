<?php

namespace Tests\Feature\Concerns;

use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/** Outils des tests de l'espace étudiant (M4) : comptes fictifs uniquement. */
trait EspaceEtudiantOutils
{
    protected const MOT_DE_PASSE = 'Mot-de-passe-fictif-42';

    /** Compte étudiant actif, lié à la fiche, sans obligation de changer de mot de passe. */
    protected function avecCompte(Etudiant $etudiant, bool $doitChanger = false): User
    {
        $user = User::factory()->create([
            'name' => $etudiant->nom,
            'email' => "etudiant-{$etudiant->id}@etudiants.uniki-hub.invalid",
            'password' => self::MOT_DE_PASSE,
            'doit_changer_mot_de_passe' => $doitChanger,
        ]);
        $user->assignRole('etudiant');
        $etudiant->update(['user_id' => $user->id]);

        return $user;
    }

    protected function seConnecter(string $matricule, string $motDePasse = self::MOT_DE_PASSE)
    {
        return $this->post(route('etudiant.connexion.envoyer'), ['matricule' => $matricule, 'mot_de_passe' => $motDePasse]);
    }

    /** Deuxième étudiant fictif, avec son compte, une inscription, un paiement rapproché et un reçu. */
    protected function autreEtudiant(): array
    {
        $autre = $this->etudiant('T-002');
        $this->inscrire($autre, $this->annee, $this->auditoire);
        $compte = $this->avecCompte($autre);
        $paiement = $this->paiementRapproche(400, 'USD', '2026-11-02', ['etudiant_id' => $autre->id, 'reference_banque' => 'BQ-AUTRE-1']);
        $recu = \App\Models\Recu::create(['etudiant_id' => $autre->id, 'reference' => 'REF-AUTRE', 'fichier' => 'recus/'.$autre->id.'/autre.pdf', 'statut' => 'en_attente']);
        \Illuminate\Support\Facades\Storage::disk(\App\Models\Recu::DISQUE)->put($recu->fichier, '%PDF-1.4 fictif de l\'autre');

        return compact('autre', 'compte', 'paiement', 'recu');
    }
}
