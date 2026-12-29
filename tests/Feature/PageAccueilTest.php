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
            ->assertDontSee('Laravel');
    }
}
