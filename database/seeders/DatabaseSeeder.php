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

        // Formats de matricule : à définir par le super administrateur (vides tant que non décidés).
        Parametre::firstOrCreate(['cle' => 'matricule_etudiant_format'], ['description' => "Format des matricules des étudiants (à définir)"]);
        Parametre::firstOrCreate(['cle' => 'matricule_personnel_format'], ['description' => "Format des matricules du personnel (le préfixe vient de la catégorie)"]);

        // Préfixe du numéro des reçus officiels PDF de l'espace étudiant (vide tant que non décidé).
        Parametre::firstOrCreate(['cle' => 'recu_officiel_prefixe'], ['description' => "Préfixe du numéro des reçus officiels PDF (ex. « UK-R- » ; le numéro suit l'identifiant du paiement)"]);
    }
}
