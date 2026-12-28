<?php

namespace Database\Seeders;

use App\Models\Devise;
use App\Models\Parametre;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Données de base uniquement : rôles, devises et réglages vides.
 * Facultés, départements, auditoires, frais, etc. sont saisis dans l'application.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (User::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        Devise::firstOrCreate(['code' => 'USD'], ['nom' => 'Dollar américain', 'symbole' => '$', 'reference' => true]);
        Devise::firstOrCreate(['code' => 'CDF'], ['nom' => 'Franc congolais', 'symbole' => 'FC', 'reference' => false]);

        // Matricules : saisis à la main (aucun format imposé). Ces réglages, vides, sont facultatifs : s'ils sont
        // renseignés, la génération automatique est possible ; vides, la saisie du matricule est obligatoire.
        Parametre::firstOrCreate(['cle' => 'matricule_etudiant_format'], ['description' => "Format des matricules des étudiants (facultatif : vide = saisie manuelle)"]);
        Parametre::firstOrCreate(['cle' => 'matricule_personnel_format'], ['description' => "Format des matricules du personnel (facultatif : vide = saisie manuelle ; le préfixe vient de la catégorie)"]);

        // Préfixe du numéro des reçus officiels PDF : « UNIKI- » à la création SEULEMENT. Une valeur existante
        // (même vide, même modifiée par le super administrateur) n'est jamais remplacée par un nouveau passage.
        Parametre::firstOrCreate(['cle' => 'recu_officiel_prefixe'], ['valeur' => 'UNIKI-', 'description' => "Préfixe du numéro des reçus officiels PDF (le numéro suit : identifiant du paiement sur 6 chiffres, ex. « UNIKI-000123 »)"]);
    }
}
