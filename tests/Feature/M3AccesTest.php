<?php

namespace Tests\Feature;

use App\Filament\Resources\Etudiants\Pages\EditEtudiant;
use App\Filament\Resources\Etudiants\RelationManagers\PaiementsRelationManager;
use App\Filament\Resources\Etudiants\RelationManagers\SituationFinanciereRelationManager;
use App\Models\Paiement;
use App\Models\Recu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Accès par rôle aux écrans financiers, situation financière, fichiers de reçus privés. Données fictives. */
class M3AccesTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    private const PAGES_FINANCES = ['/admin/paiements', '/admin/paiements/create', '/admin/imports-banque', '/admin/recus', '/admin/ecarts'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
    }

    public function test_controle_recus_et_administrateurs_ouvrent_tous_les_ecrans_financiers(): void
    {
        $this->paiementRapproche(400);
        Recu::create(['etudiant_id' => $this->etudiant->id]);

        foreach (['controle_recus', 'super_admin', 'service_numerique'] as $role) {
            $this->actingAs($this->utilisateur($role));
            foreach (self::PAGES_FINANCES as $page) {
                $this->get($page)->assertOk();
            }
        }
    }

    public function test_les_autres_roles_n_ouvrent_aucun_ecran_financier(): void
    {
        foreach (['scolarite', 'comite', 'chef_de_service'] as $role) {
            $this->actingAs($this->utilisateur($role));
            foreach (self::PAGES_FINANCES as $page) {
                $this->get($page)->assertForbidden();
            }
        }
    }

    public function test_etudiant_personnel_et_visiteur_n_entrent_pas_dans_le_panneau(): void
    {
        foreach (['etudiant', 'personnel'] as $role) {
            $this->actingAs($this->utilisateur($role));
            foreach (self::PAGES_FINANCES as $page) {
                $this->get($page)->assertForbidden();
            }
        }
        auth()->logout();
        foreach (self::PAGES_FINANCES as $page) {
            $this->get($page)->assertRedirect(); // vers la connexion
        }
    }

    public function test_un_compte_inactif_est_refuse(): void
    {
        $u = $this->utilisateur('controle_recus');
        $u->update(['actif' => false]);
        $this->actingAs($u)->get('/admin/paiements')->assertForbidden();
    }

    public function test_controle_recus_n_a_pas_acces_au_parametrage_aux_etudiants_ni_au_personnel(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $interdits = ['/admin/etudiants', "/admin/etudiants/{$this->etudiant->id}/edit", '/admin/etudiants/create', '/admin/personnels', '/admin/facultes', '/admin/auditoires',
            '/admin/frais', '/admin/frais-connexes', '/admin/taux-changes', '/admin/devises', '/admin/annees-academiques', '/admin/parametres', '/admin/users', '/admin/services'];

        foreach ($interdits as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/admin')->assertOk(); // le tableau de bord de base reste accessible
    }

    public function test_les_ecrans_financiers_sont_en_lecture_seule_sauf_saisie(): void
    {
        $p = $this->paiementRapproche(400);
        $this->actingAs($this->utilisateur('super_admin'));

        $this->get("/admin/paiements/{$p->id}/edit")->assertNotFound();
        $this->get('/admin/recus/create')->assertNotFound();
        $this->get('/admin/ecarts/create')->assertNotFound();
        $this->assertFalse(\App\Filament\Resources\Paiements\PaiementResource::canDelete($p));
        $this->assertFalse(\App\Filament\Resources\Recus\RecuResource::canDeleteAny());
    }

    public function test_la_scolarite_voit_la_situation_financiere_mais_ne_modifie_rien_cote_finances(): void
    {
        $this->paiementRapproche(400);
        $this->actingAs($this->utilisateur('scolarite'));

        $this->get("/admin/etudiants/{$this->etudiant->id}/edit")->assertOk();

        Livewire::test(SituationFinanciereRelationManager::class, ['ownerRecord' => $this->etudiant, 'pageClass' => EditEtudiant::class])
            ->assertSuccessful()
            ->assertSee('2026-2027')
            ->assertSee('1 000,00 USD')   // attendu
            ->assertSee('600,00 USD')     // reste
            ->assertSee('1 / 3')
            ->assertTableActionExists('detail');
        Livewire::test(PaiementsRelationManager::class, ['ownerRecord' => $this->etudiant, 'pageClass' => EditEtudiant::class])
            ->assertSuccessful()->assertCountTableRecords(1);
    }

    public function test_detail_de_la_situation_par_tranche(): void
    {
        $this->connexe('Carte', 20);
        $this->paiementRapproche(500);
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(SituationFinanciereRelationManager::class, ['ownerRecord' => $this->etudiant, 'pageClass' => EditEtudiant::class])
            ->assertTableActionExists('detail', null, $this->inscription);

        $s = app(\App\Services\SituationFinanciere::class)->pourInscription($this->inscription);
        $html = view('filament.situation-detail', ['s' => $s])->render();
        foreach (['Frais académiques – n° 2', 'Partielle', 'Non payée', 'Payée', 'Carte (frais connexe)', '100,00 USD'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
    }

    public function test_sans_taux_la_situation_signale_le_paiement_exclu(): void
    {
        $this->paiementRapproche(750000, 'CDF', '2026-11-05');
        \App\Models\TauxChange::query()->delete();
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(SituationFinanciereRelationManager::class, ['ownerRecord' => $this->etudiant, 'pageClass' => EditEtudiant::class])
            ->assertSee('Taux de change')->assertSee('1 000,00 USD');
    }

    public function test_comite_chef_et_etudiant_ne_voient_pas_la_situation_financiere(): void
    {
        foreach (['comite', 'chef_de_service', 'etudiant'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $this->get("/admin/etudiants/{$this->etudiant->id}/edit")->assertForbidden();
        }
    }

    // ---- Fichiers de reçus : disque privé uniquement ----

    public function test_les_recus_sont_sur_un_disque_prive_hors_de_public(): void
    {
        $this->assertSame('local', Recu::DISQUE);
        $racine = realpath(config('filesystems.disks.'.Recu::DISQUE.'.root')) ?: config('filesystems.disks.'.Recu::DISQUE.'.root');
        $this->assertStringNotContainsString(public_path(), $racine);
        $this->assertStringContainsString('storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'private', $racine);
        $this->assertNotSame('public', Recu::DISQUE);
        $this->assertNull(config('filesystems.disks.'.Recu::DISQUE.'.url')); // aucune URL publique
    }

    private function recuAvecFichier(): Recu
    {
        Storage::fake(Recu::DISQUE);
        Storage::disk(Recu::DISQUE)->put('recus/fictif.pdf', '%PDF-1.4 fictif');

        return Recu::create(['etudiant_id' => $this->etudiant->id, 'fichier' => 'recus/fictif.pdf']);
    }

    public function test_le_fichier_d_un_recu_n_est_servi_qu_aux_personnes_autorisees(): void
    {
        $recu = $this->recuAvecFichier();

        foreach (['controle_recus', 'super_admin', 'service_numerique'] as $role) {
            $this->actingAs($this->utilisateur($role))->get(route('recus.fichier', $recu))->assertOk();
        }
        $proprietaire = $this->utilisateur('etudiant');
        $this->etudiant->update(['user_id' => $proprietaire->id]);
        $this->actingAs($proprietaire)->get(route('recus.fichier', $recu))->assertOk(); // son propre reçu (M4)

        foreach (['scolarite', 'comite', 'chef_de_service', 'personnel'] as $role) {
            $this->actingAs($this->utilisateur($role))->get(route('recus.fichier', $recu))->assertForbidden();
        }
        // M4 : pour un étudiant (autre que le propriétaire) et un visiteur, rien ne révèle que le reçu existe.
        $this->actingAs($this->utilisateur('etudiant'))->get(route('recus.fichier', $recu))->assertNotFound();
        auth()->logout();
        $this->get(route('recus.fichier', $recu))->assertRedirect(route('etudiant.connexion'));
    }

    public function test_fichier_introuvable_ou_compte_inactif(): void
    {
        $recu = $this->recuAvecFichier();
        $sans = Recu::create(['etudiant_id' => $this->etudiant->id, 'fichier' => 'recus/absent.pdf']);
        $u = $this->utilisateur('controle_recus');

        $this->actingAs($u)->get(route('recus.fichier', $sans))->assertNotFound();
        $u->update(['actif' => false]);
        $this->actingAs($u->fresh())->get(route('recus.fichier', $recu))->assertForbidden();
    }

    public function test_aucun_fichier_de_recu_dans_public(): void
    {
        $recu = $this->recuAvecFichier();

        $this->assertFalse(Storage::disk('public')->exists($recu->fichier));
        $this->assertFileDoesNotExist(public_path($recu->fichier));
        $this->assertNotSame(200, $this->get('/storage/'.$recu->fichier)->getStatusCode()); // jamais servi sans autorisation
    }

    public function test_la_liste_des_recus_propose_valider_et_rejeter_au_service_de_controle(): void
    {
        $recu = $this->recuAvecFichier();
        $this->actingAs($this->utilisateur('controle_recus'));

        Livewire::test(\App\Filament\Resources\Recus\Pages\ListRecus::class)
            ->assertCanSeeTableRecords([$recu])
            ->assertTableActionVisible('voir', $recu)
            ->callTableAction('rejeter', $recu, ['motif' => ''])->assertHasTableActionErrors(['motif' => 'required']);
        $this->assertSame('en_attente', $recu->fresh()->statut);

        Livewire::test(\App\Filament\Resources\Recus\Pages\ListRecus::class)
            ->callTableAction('rejeter', $recu, ['motif' => 'Photo floue'])
            ->assertTableActionHidden('valider', $recu)
            ->filterTable('statut', 'rejete')->assertCanSeeTableRecords([$recu]);

        $this->assertSame('rejete', $recu->fresh()->statut);
        $this->assertSame('Photo floue', $recu->fresh()->motif_rejet);

        $autre = Recu::create(['etudiant_id' => $this->etudiant->id]);
        Livewire::test(\App\Filament\Resources\Recus\Pages\ListRecus::class)
            ->callTableAction('valider', $autre);
        $this->assertSame('valide', $autre->fresh()->statut);
    }

    public function test_la_liste_des_recus_filtre_les_recus_sans_paiement(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $sans = Recu::create(['etudiant_id' => $this->etudiant->id]);
        $lie = Recu::create(['etudiant_id' => $this->etudiant->id, 'paiement_id' => $this->paiementRapproche(400)->id]);

        Livewire::test(\App\Filament\Resources\Recus\Pages\ListRecus::class)
            ->filterTable('sans_paiement', true)->assertCanSeeTableRecords([$sans])->assertCanNotSeeTableRecords([$lie]);
        $this->get('/admin/ecarts')->assertOk()->assertSee('Reçus sans paiement (1)');
    }

    public function test_pages_avec_donnees_et_rapport_d_import(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $h = \App\Models\ImportBanque::create(['fichier' => 'releve.csv', 'importe_par' => auth()->id(), 'importe_le' => now(), 'rapport' => "Ligne 3 (erreur) : Montant invalide"]);
        $this->paiementRapproche(400);
        $this->paiementRapproche(123, 'USD', '2026-11-02', ['statut_rapprochement' => 'ecart', 'type_ecart' => 'sans_inscription', 'motif_ecart' => 'Test']);

        $this->get('/admin/paiements')->assertOk()->assertSee('NomT-001');
        $this->get('/admin/ecarts')->assertOk()->assertSee('Étudiant sans inscription');
        Livewire::test(\App\Filament\Resources\ImportsBanque\Pages\ListImportsBanque::class)
            ->assertCanSeeTableRecords([$h])
            ->assertTableActionExists('rapport', null, $h);
        $this->assertStringContainsString('Montant invalide', view('filament.rapport-import', ['import' => $h])->render());
    }

    public function test_role_controle_recus_ouvre_le_panneau(): void
    {
        $this->assertContains('controle_recus', User::ROLES_PANNEAU);
        $this->assertNotContains('etudiant', User::ROLES_PANNEAU);
    }

    public function test_filtres_de_la_liste_des_paiements(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $a = $this->paiementRapproche(400);
        $b = $this->paiementRapproche(750000, 'CDF', '2026-11-02', ['source' => 'import_banque']);
        $c = $this->paiementRapproche(5, 'USD', '2026-11-03', ['statut_rapprochement' => 'ecart', 'type_ecart' => 'sans_inscription']);
        $d = $this->paiementRapproche(7, 'USD', '2026-11-03', ['annule_le' => now(), 'motif_annulation' => 'Erreur']);

        Livewire::test(\App\Filament\Resources\Paiements\Pages\ListPaiements::class)
            ->assertCanSeeTableRecords([$a, $b, $c, $d])
            ->filterTable('devise', 'CDF')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $c])
            ->removeTableFilters()->filterTable('source', 'import_banque')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a])
            ->removeTableFilters()->filterTable('type_ecart', 'sans_inscription')->assertCanSeeTableRecords([$c])->assertCanNotSeeTableRecords([$a])
            ->removeTableFilters()->filterTable('statut_rapprochement', 'rapproche')->assertCanSeeTableRecords([$a, $b])->assertCanNotSeeTableRecords([$c])
            ->removeTableFilters()->filterTable('annules', true)->assertCanSeeTableRecords([$d])->assertCanNotSeeTableRecords([$a]);
    }
}
