<?php

namespace Tests\Feature;

use App\Models\Parametre;
use App\Support\Matricule;
use App\Support\MatriculePersonnel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Décision : matricules étudiants et personnel saisis à la main, aucun format imposé (générateurs facultatifs). */
class MatriculesManuelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_apres_le_seeder_aucun_format_de_matricule_n_est_impose(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // relancer ne change rien

        $this->assertNull(Matricule::format());
        $this->assertNull(MatriculePersonnel::format());
        $this->assertNull(Matricule::generer('DR', 2026));
        $this->assertNull(Parametre::lire('matricule_etudiant_format'));
        $this->assertNull(Parametre::lire('matricule_personnel_format'));
    }

    public function test_le_generateur_reste_facultatif_et_n_ecrase_pas_un_reglage_existant(): void
    {
        $this->seed(DatabaseSeeder::class);
        Parametre::where('cle', 'matricule_etudiant_format')->update(['valeur' => '{SIGLE}-{SEQ:3}']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame('DR-001', Matricule::generer('DR', 2026));
    }
}
