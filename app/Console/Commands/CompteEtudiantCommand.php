<?php

namespace App\Console\Commands;

use App\Models\Etudiant;
use App\Services\CompteEtudiant;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pour le Service Numérique (accès SSH, sans connexion au panneau) : crée ou réinitialise le compte d'UN étudiant, par son matricule.
 * Le mot de passe temporaire n'est affiché qu'ici, une seule fois.
 */
#[Signature('etudiants:compte {matricule : Matricule exact de l\'étudiant}')]
#[Description("Crée ou réinitialise le compte de l'espace étudiant (mot de passe temporaire affiché une seule fois)")]
class CompteEtudiantCommand extends Command
{
    public function handle(CompteEtudiant $comptes): int
    {
        $etudiant = Etudiant::where('matricule', trim($this->argument('matricule')))->first();
        if (! $etudiant) {
            $this->error('Aucun étudiant (non archivé) avec ce matricule.');

            return self::FAILURE;
        }

        try {
            $r = $comptes->creerOuReinitialiser($etudiant, null, 'ligne de commande');
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($r['cree'] ? 'Compte créé' : 'Mot de passe réinitialisé')." pour {$etudiant->matricule} ({$etudiant->nom_complet}).");
        $this->line('Mot de passe temporaire (affiché une seule fois, à transmettre en main propre) : '.$r['mot_de_passe']);
        $this->line("L'étudiant devra le changer à sa première connexion.");

        return self::SUCCESS;
    }
}
