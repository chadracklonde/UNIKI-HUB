<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageAccueilTest extends TestCase
{
    use RefreshDatabase;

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
}
