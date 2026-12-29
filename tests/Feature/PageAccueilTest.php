<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

class PageAccueilTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    public function test_la_page_d_accueil_propose_l_espace_etudiant_et_l_administration(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Uniki Hub')
            ->assertSee(route('etudiant.connexion'), false)
            ->assertSee(url('/admin'), false)
            ->assertSee('images/campus-universite-de-kindu.webp', false)
            ->assertSee('css/accueil.css', false)
            ->assertSee('Comment accéder à votre espace')
            ->assertDontSee('Laravel');
    }

    public function test_les_fichiers_de_la_page_d_accueil_existent_et_restent_legers(): void
    {
        $this->assertFileExists(public_path('images/campus-universite-de-kindu.webp'));
        $this->assertLessThan(300 * 1024, filesize(public_path('images/campus-universite-de-kindu.webp')));
        $this->assertFileExists(public_path('css/accueil.css'));
        $this->assertStringNotContainsString('<script', $this->get('/')->getContent());
    }

    public function test_la_page_d_accueil_renvoie_vers_le_site_de_l_universite(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="https://univ-kindu.ac.cd"', false)
            ->assertSee("Site de l'Université", false);
    }

    public function test_l_adresse_du_site_de_l_universite_se_regle_par_configuration(): void
    {
        config(['uniki.site_universite' => 'https://exemple.test']);

        $this->get('/')->assertSee('href="https://exemple.test"', false);
    }

    public function test_la_connexion_etudiant_propose_l_accueil_et_le_site_de_l_universite(): void
    {
        $this->get(route('etudiant.connexion'))
            ->assertOk()
            ->assertSee('href="'.route('accueil').'"', false)
            ->assertSee('Accueil de la plateforme')
            ->assertSee('href="https://univ-kindu.ac.cd"', false);
    }

    public function test_la_connexion_administration_propose_l_accueil_et_le_site_de_l_universite(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Accueil de la plateforme')
            ->assertSee("Site de l'Université", false)
            ->assertSee('href="https://univ-kindu.ac.cd"', false);
    }

    public function test_le_menu_du_compte_administration_renvoie_vers_l_accueil_et_le_site_de_l_universite(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->actingAs($this->utilisateur('super_admin'))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Accueil de la plateforme')
            ->assertSee("Site de l'Université")
            ->assertSee('href="https://univ-kindu.ac.cd"', false);
    }
}
