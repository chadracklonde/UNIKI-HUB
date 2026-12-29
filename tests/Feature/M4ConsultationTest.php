<?php

namespace Tests\Feature;

use App\Models\Departement;
use App\Models\Paiement;
use App\Models\Recu;
use App\Services\SituationFinanciere;
use App\Support\Montant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** F4.2 : consultation de la fiche, de la situation financière, des paiements et des reçus ; isolation entre étudiants. */
class M4ConsultationTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        Storage::fake(Recu::DISQUE);
        $this->etudiant->update(['postnom' => 'Postnom', 'prenom' => 'Prenom', 'province_origine' => 'Maniema', 'telephone' => '+243000000']);
        $this->avecCompte($this->etudiant);
    }

    public function test_toutes_les_pages_s_affichent(): void
    {
        $paiement = $this->paiementRapproche(400, 'USD', '2026-11-01', ['reference_banque' => 'BQ-1']);
        $this->actingAs($this->etudiant->user);

        foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer', 'etudiant.mot-de-passe'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('Uniki Hub')->assertSee('lang="fr"', false);
        }
        $this->get(route('etudiant.connexion'))->assertRedirect(route('etudiant.accueil'));
        $this->get(route('etudiant.recu-officiel', $paiement->id))->assertOk();
    }

    public function test_la_fiche_montre_l_identite_l_inscription_et_l_historique_en_lecture_seule(): void
    {
        $dep = Departement::create(['faculte_id' => $this->faculte->id, 'nom' => 'Département fictif']);
        $this->auditoire->update(['departement_id' => $dep->id]);
        $ancienne = \App\Models\AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31', 'en_cours' => false, 'cloturee' => true]);
        $this->inscrire($this->etudiant, $ancienne, $this->auditoire);

        $this->actingAs($this->etudiant->user)->get(route('etudiant.accueil'))
            ->assertOk()
            ->assertSee('T-001')->assertSee('NomT-001 Postnom Prenom')->assertSee('Maniema')
            ->assertSee('Faculté fictive')->assertSee('Département fictif')->assertSee('Licence 1')->assertSee('2026-2027')
            ->assertSee('2025-2026') // historique
            ->assertSee('lecture seule')
            ->assertDontSee('<form method="post" action="'.route('etudiant.deposer.envoyer').'"', false);

        // Aucune route ne permet de modifier la fiche.
        $this->put('/etudiant', ['nom' => 'Pirate'])->assertStatus(405);
        $this->post('/etudiant', ['nom' => 'Pirate'])->assertStatus(405);
        $this->assertSame('NomT-001', $this->etudiant->fresh()->nom);
    }

    public function test_la_situation_financiere_affichee_vient_de_situation_financiere(): void
    {
        $this->connexe('Carte étudiant', 25);
        $this->paiementRapproche(400, 'USD', '2026-11-01');
        $this->paiementRapproche(100000, 'CDF', '2026-11-05'); // 100 000 × 0,0004 = 40 USD

        $situation = app(SituationFinanciere::class)->pourEtudiant($this->etudiant)->first();
        $m = fn ($c) => Montant::formater($c, 'USD');

        $this->assertSame(102500, $situation['attendu']);
        $this->assertSame(44000, $situation['paye']);

        $page = $this->actingAs($this->etudiant->user)->get(route('etudiant.situation'))->assertOk();
        $page->assertSee($m($situation['attendu']))->assertSee($m($situation['paye']))->assertSee($m($situation['reste']))
            ->assertSee($situation['tranches_payees'].' / '.$situation['tranches_total'])
            ->assertSee('Carte étudiant')->assertSee('tranche 1')->assertSee('Payée')->assertSee('Partielle');
    }

    public function test_les_alertes_du_service_sont_traduites_en_langage_clair(): void
    {
        $this->paiementRapproche(50000, 'CDF', '2026-09-15'); // avant le premier taux : exclu du total
        $this->connexe('Frais en francs', 10000, [], null, 'CDF');
        \App\Models\TauxChange::query()->delete();            // plus aucun taux : le frais en CDF est aussi non convertible

        $page = $this->actingAs($this->etudiant->user)->get(route('etudiant.situation'))->assertOk();
        $page->assertSeeText("n'est pas encore compté dans le total payé")
            ->assertSee('15/09/2026')
            ->assertSee('peut être incomplet')
            ->assertDontSee('Taux de change CDF→USD manquant') // texte technique du service : jamais montré tel quel
            ->assertDontSee('paiement exclu du total');
    }

    public function test_les_paiements_en_ecart_ou_annules_ne_sont_pas_montres_et_les_rapproches_le_sont(): void
    {
        $this->paiementRapproche(400, 'USD', '2026-11-01', ['reference_banque' => 'BQ-OK']);
        $this->paiementRapproche(300, 'USD', '2026-11-02', ['reference_banque' => 'BQ-ECART', 'statut_rapprochement' => 'ecart', 'type_ecart' => 'sans_inscription', 'motif_ecart' => 'motif interne']);
        $this->paiementRapproche(300, 'USD', '2026-11-03', ['reference_banque' => 'BQ-ANNULE', 'annule_le' => now(), 'motif_annulation' => 'doublon']);

        $this->actingAs($this->etudiant->user)->get(route('etudiant.paiements'))->assertOk()
            ->assertSee('BQ-OK')->assertDontSee('BQ-ECART')->assertDontSee('BQ-ANNULE')->assertDontSee('motif interne');
    }

    public function test_les_recus_s_affichent_avec_leur_statut_et_le_motif_de_rejet(): void
    {
        Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-ATTENTE', 'statut' => 'en_attente']);
        Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-VALIDE', 'statut' => 'valide']);
        Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-REJETE', 'statut' => 'rejete', 'motif_rejet' => 'Photo illisible']);

        $this->actingAs($this->etudiant->user)->get(route('etudiant.paiements'))
            ->assertSee('R-ATTENTE')->assertSee('En attente')
            ->assertSee('R-VALIDE')->assertSee('Validé')
            ->assertSee('R-REJETE')->assertSee('Rejeté')->assertSee('Motif : Photo illisible');
    }

    public function test_aucune_donnee_d_un_autre_etudiant_n_apparait(): void
    {
        $x = $this->autreEtudiant();
        $x['autre']->update(['province_origine' => 'Province-secrete']);

        foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer'] as $route) {
            $this->actingAs($this->etudiant->user)->get(route($route))->assertOk()
                ->assertDontSee('T-002')->assertDontSee('NomT-002')->assertDontSee('REF-AUTRE')->assertDontSee('BQ-AUTRE-1')->assertDontSee('Province-secrete');
        }
    }

    public function test_isolation_les_fichiers_de_recu_d_un_autre_etudiant_ne_se_devinent_pas(): void
    {
        $x = $this->autreEtudiant();
        $mien = Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-MIEN', 'fichier' => 'recus/mien.pdf']);
        Storage::disk(Recu::DISQUE)->put('recus/mien.pdf', '%PDF-1.4 fictif');
        $this->actingAs($this->etudiant->user);

        $this->get(route('recus.fichier', $mien))->assertOk();
        $this->get(route('recus.fichier', $x['recu']))->assertNotFound();      // existant mais à un autre
        $this->get('/recus/999999/fichier')->assertNotFound();                  // inexistant : même réponse
        $this->get('/recus/abc/fichier')->assertNotFound();
        // Les identifiants voisins (1, 2, ..., n+5) ne livrent jamais le fichier d'un autre.
        foreach (range(1, $x['recu']->id + 5) as $id) {
            if ($id !== $mien->id) {
                $this->get(route('recus.fichier', $id))->assertNotFound();
            }
        }
    }

    public function test_isolation_le_recu_officiel_d_un_autre_etudiant_est_introuvable(): void
    {
        $x = $this->autreEtudiant();
        $mien = $this->paiementRapproche(400, 'USD', '2026-11-01', ['reference_banque' => 'BQ-MIEN']);
        $this->actingAs($this->etudiant->user);

        $this->get(route('etudiant.recu-officiel', $mien->id))->assertOk();
        $this->get(route('etudiant.recu-officiel', $x['paiement']->id))->assertNotFound();
        $this->get(route('etudiant.recu-officiel', 999999))->assertNotFound();
        $this->get('/etudiant/paiements/abc/recu-officiel')->assertNotFound();
        $this->get('/etudiant/paiements/-1/recu-officiel')->assertNotFound();
        foreach (range(1, $x['paiement']->id + 5) as $id) {
            if ($id !== $mien->id) {
                $this->get(route('etudiant.recu-officiel', $id))->assertNotFound();
            }
        }
    }

    public function test_aucune_route_de_l_espace_n_accepte_un_identifiant_d_etudiant(): void
    {
        $x = $this->autreEtudiant();
        $this->actingAs($this->etudiant->user);

        // Un paramètre d'URL ou de formulaire ne change jamais l'étudiant servi.
        $this->get(route('etudiant.accueil', ['etudiant' => $x['autre']->id, 'etudiant_id' => $x['autre']->id, 'matricule' => 'T-002']))
            ->assertOk()->assertSee('T-001')->assertDontSee('T-002');
        $this->get(route('etudiant.situation', ['etudiant_id' => $x['autre']->id]))->assertOk()->assertDontSee('BQ-AUTRE-1');
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'etudiant')) {
                $this->assertDoesNotMatchRegularExpression('/\{(etudiant|recu|inscription)\}/', $route->uri());
            }
        }
    }

    public function test_pages_legeres_sans_gros_scripts(): void
    {
        $this->actingAs($this->etudiant->user);
        foreach (['etudiant.accueil', 'etudiant.situation', 'etudiant.paiements', 'etudiant.deposer', 'etudiant.mot-de-passe'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('livewire', strtolower($html));
            // Aucune ressource externe. Seul le lien de navigation vers le site de l'Université est admis (ce n'est pas une ressource chargée).
            $sansLienSite = str_replace('<a href="'.config('uniki.site_universite').'"', '<a href="#"', $html);
            $this->assertDoesNotMatchRegularExpression('#(src|href)="https?://(?!'.preg_quote(parse_url(url('/'), PHP_URL_HOST), '#').')#', $sansLienSite);
            $this->assertLessThan(20000, strlen($html), "$route : page trop lourde");
        }
        $this->assertLessThan(8000, filesize(public_path('css/etudiant.css')));
        $this->assertSame(1, substr_count($this->get(route('etudiant.accueil'))->getContent(), 'rel="stylesheet"'));
    }
}
