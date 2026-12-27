<?php

namespace Tests\Feature;

use App\Filament\Resources\Ecarts\Pages\ListEcarts;
use App\Filament\Resources\ImportsBanque\Pages\ListImportsBanque;
use App\Filament\Resources\Paiements\Pages\CreatePaiement;
use App\Filament\Resources\Paiements\Pages\ListPaiements;
use App\Imports\ImportPaiements;
use App\Models\AnneeAcademique;
use App\Models\ImportBanque;
use App\Models\Paiement;
use App\Models\Recu;
use App\Models\TauxChange;
use App\Services\Rapprochement;
use App\Services\ValidationRecus;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Import des paiements, rapprochement, écarts, reçus (F3.2, F3.3, F3.5). Données fictives uniquement. */
class M3RapprochementTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
    }

    private function ligne(array $surcharge = []): array
    {
        return array_merge([
            'matricule' => 'T-001', 'reference_recu' => '', 'montant' => '400', 'devise' => 'USD',
            'date_paiement' => '05/11/2026', 'reference_banque' => 'BQ-0001',
        ], $surcharge);
    }

    private function importer(array $lignes): ImportPaiements
    {
        return (new ImportPaiements)->traiter($lignes);
    }

    private function paiement(array $extra = []): Paiement
    {
        return Paiement::create($extra + ['montant' => 400, 'devise' => 'USD', 'date_paiement' => '2026-11-05', 'source' => 'saisie', 'reference_origine' => 'T-001']);
    }

    // ---- Import ----

    public function test_import_cree_et_rapproche_par_matricule(): void
    {
        $r = $this->importer([$this->ligne(), $this->ligne(['montant' => '750 000', 'devise' => 'cdf', 'reference_banque' => 'BQ-0002'])]);

        $this->assertSame(2, $r->crees);
        $this->assertSame(2, $r->rapproches);
        $p = Paiement::where('reference_banque', 'BQ-0001')->firstOrFail();
        $this->assertSame($this->etudiant->id, $p->etudiant_id);
        $this->assertSame($this->annee->id, $p->annee_academique_id);
        $this->assertSame('rapproche', $p->statut_rapprochement);
        $this->assertSame('import_banque', $p->source);
        $this->assertSame('2026-11-05', $p->date_paiement->toDateString());
        $this->assertSame('750000.00', Paiement::where('reference_banque', 'BQ-0002')->value('montant'));
    }

    public function test_rapprochement_par_reference_du_recu(): void
    {
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'RC-2026-77', 'fichier' => 'recus/x.pdf']);

        $r = $this->importer([$this->ligne(['matricule' => '', 'reference_recu' => 'RC-2026-77'])]);

        $this->assertSame(1, $r->rapproches);
        $p = Paiement::firstOrFail();
        $this->assertSame($this->etudiant->id, $p->etudiant_id);
        $this->assertSame($p->id, $recu->fresh()->paiement_id); // le reçu est rattaché à son paiement
        $this->assertSame(0, Recu::sansPaiement()->count());
    }

    public function test_doublons_par_reference_banque_jamais_ecrases(): void
    {
        $this->importer([$this->ligne()]);

        $r = $this->importer([
            $this->ligne(['montant' => '999']),                            // déjà en base
            $this->ligne(['reference_banque' => 'BQ-0002']),                // nouveau
            $this->ligne(['reference_banque' => 'BQ-0002', 'montant' => '300']), // doublon dans le fichier
        ]);

        $this->assertSame(1, $r->crees);
        $this->assertSame([2 => 'Référence banque BQ-0001 déjà importée.', 4 => 'Référence banque BQ-0002 en double dans le fichier (ligne 3).'], $r->doublons);
        $this->assertSame('400.00', Paiement::where('reference_banque', 'BQ-0001')->value('montant'));
        $this->assertSame(2, Paiement::count());
    }

    public function test_les_lignes_en_erreur_sont_listees_sans_bloquer_les_autres(): void
    {
        $r = $this->importer([
            $this->ligne(['devise' => 'EUR', 'reference_banque' => 'E1']),
            $this->ligne(['montant' => 'abc', 'reference_banque' => 'E2']),
            $this->ligne(['montant' => '-5', 'reference_banque' => 'E3']),
            $this->ligne(['date_paiement' => '31/02/2026', 'reference_banque' => 'E4']),
            $this->ligne(['reference_banque' => '']),
            $this->ligne(['reference_banque' => 'OK']),
            ['matricule' => '', 'montant' => '', 'devise' => '', 'date_paiement' => '', 'reference_banque' => ''], // ligne vide : ignorée
        ]);

        $this->assertSame(1, $r->crees);
        $this->assertSame([2, 3, 4, 5, 6], array_keys($r->erreurs));
        $this->assertStringContainsString('Devise', $r->erreurs[2]);
        $this->assertStringContainsString('Montant', $r->erreurs[3]);
        $this->assertStringContainsString('invalide', $r->erreurs[5]);
        $this->assertStringContainsString('Référence banque manquante', $r->erreurs[6]);
        $this->assertSame(6, $r->total());
        $this->assertStringContainsString('Ligne 2 (erreur)', $r->rapport());
    }

    public function test_montants_formats_usuels(): void
    {
        $r = $this->importer([
            $this->ligne(['montant' => '1 250,50', 'reference_banque' => 'M1']),
            $this->ligne(['montant' => 400.0, 'reference_banque' => 'M2', 'date_paiement' => 46331]), // nombre et date Excel
        ]);

        $this->assertSame(2, $r->crees);
        $this->assertSame('1250.50', Paiement::where('reference_banque', 'M1')->value('montant'));
        $this->assertSame('2026-11-05', Paiement::where('reference_banque', 'M2')->value('date_paiement')->toDateString());
    }

    public function test_import_fichier_excel_et_csv_via_l_ecran_puis_suppression_du_fichier(): void
    {
        Storage::fake('local');
        $this->actingAs($this->utilisateur('controle_recus'));
        $csv = "matricule,reference_recu,montant,devise,date_paiement,reference_banque\nT-001,,400,USD,05/11/2026,BQ-9\nINCONNU,,50,USD,05/11/2026,BQ-10\nT-001,,400,USD,05/11/2026,BQ-9\nT-001,,x,USD,05/11/2026,BQ-11\n";

        Livewire::test(ListImportsBanque::class)
            ->callAction('importer', ['fichier' => UploadedFile::fake()->createWithContent('releve.csv', $csv)])
            ->assertHasNoActionErrors();

        $this->assertSame([], Storage::disk('local')->allFiles('imports-temporaires'));
        $h = ImportBanque::firstOrFail();
        $this->assertSame([4, 1, 1, 1, 1], [$h->lignes_total, $h->lignes_rapprochees, $h->lignes_en_ecart, $h->lignes_doublons, $h->lignes_erreurs]);
        $this->assertSame(auth()->id(), $h->importe_par);
        $this->assertNotNull($h->importe_le);
        $this->assertStringContainsString('Ligne 4 (ignorée)', $h->rapport);
        $this->assertSame(2, Paiement::where('imports_banque_id', $h->id)->count());
    }

    public function test_import_xlsx(): void
    {
        Storage::fake('local');
        $lignes = [['matricule', 'reference_recu', 'montant', 'devise', 'date_paiement', 'reference_banque'], ['T-001', '', 300, 'USD', '2026-11-05', 'X-1']];
        Excel::store(new class($lignes) implements FromArray {
            public function __construct(private array $l) {}
            public function array(): array { return $this->l; }
        }, 'p.xlsx', 'local');

        $import = new ImportPaiements;
        Excel::import($import, Storage::disk('local')->path('p.xlsx'));

        $this->assertSame(1, $import->rapproches);
    }

    public function test_fichier_illisible_ne_cree_rien(): void
    {
        Storage::fake('local');
        $this->actingAs($this->utilisateur('controle_recus'));

        Livewire::test(ListImportsBanque::class)
            ->callAction('importer', ['fichier' => UploadedFile::fake()->createWithContent('vide.csv', "\x00\x01")]);

        $this->assertSame(0, Paiement::count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports-temporaires'));
    }

    // ---- Écarts ----

    public function test_ecart_paiement_sans_etudiant(): void
    {
        $r = $this->importer([
            $this->ligne(['matricule' => 'INCONNU']),
            $this->ligne(['matricule' => '', 'reference_banque' => 'BQ-2']), // ni matricule ni reçu
        ]);

        $this->assertSame(2, $r->ecarts);
        foreach (Paiement::all() as $p) {
            $this->assertNull($p->etudiant_id);
            $this->assertSame('ecart', $p->statut_rapprochement);
            $this->assertSame('sans_etudiant', $p->type_ecart);
        }
        $this->assertSame('INCONNU', Paiement::where('reference_banque', 'BQ-0001')->value('reference_origine'));
    }

    public function test_ecart_taux_de_change_manquant(): void
    {
        $this->importer([$this->ligne(['devise' => 'CDF', 'montant' => '750000', 'date_paiement' => '15/09/2026'])]);

        $p = Paiement::firstOrFail();
        $this->assertSame('taux_manquant', $p->type_ecart);
        $this->assertSame($this->etudiant->id, $p->etudiant_id); // l'étudiant est quand même identifié
        $this->assertStringContainsString('taux', $p->motif_ecart);
    }

    public function test_ecart_montant_inattendu(): void
    {
        $this->importer([$this->ligne(['montant' => '123'])]);

        $p = Paiement::firstOrFail();
        $this->assertSame('montant_inattendu', $p->type_ecart);
        $this->assertSame('ecart', $p->statut_rapprochement);
    }

    public function test_montants_attendus_tranche_somme_de_tranches_et_frais_connexes(): void
    {
        $this->connexe('Carte', 20);
        $ok = ['400', '300', '700', '600', '1000', '20', '420', '720', '1020']; // tranches, sommes consécutives, connexe, connexe + premières tranches
        $ko = ['500', '1', '1100', '320'];

        $lignes = [];
        foreach (array_merge($ok, $ko) as $i => $m) {
            $lignes[] = $this->ligne(['montant' => $m, 'reference_banque' => "M{$i}"]);
        }
        $this->importer($lignes);

        $this->assertSame(count($ok), Paiement::where('statut_rapprochement', 'rapproche')->count());
        $this->assertEqualsCanonicalizing($ko, Paiement::where('type_ecart', 'montant_inattendu')->pluck('montant')->map(fn ($m) => (string) (int) $m)->all());
    }

    public function test_paiement_cdf_converti_compare_avec_une_petite_tolerance(): void
    {
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0005, 'date_debut' => '2027-01-01']);

        $this->importer([
            $this->ligne(['devise' => 'CDF', 'montant' => '750000', 'reference_banque' => 'C1']),  // 300,00 USD
            $this->ligne(['devise' => 'CDF', 'montant' => '598000', 'date_paiement' => '10/01/2027', 'reference_banque' => 'C2']), // 299 USD : à 1 % de 300, accepté
            $this->ligne(['devise' => 'CDF', 'montant' => '500000', 'reference_banque' => 'C3']),  // 200 USD
            $this->ligne(['devise' => 'CDF', 'montant' => '580000', 'date_paiement' => '10/01/2027', 'reference_banque' => 'C4']), // 290 USD : hors tolérance
        ]);

        $this->assertSame('rapproche', Paiement::where('reference_banque', 'C1')->value('statut_rapprochement'));
        $this->assertSame('rapproche', Paiement::where('reference_banque', 'C2')->value('statut_rapprochement'));
        $this->assertSame('montant_inattendu', Paiement::where('reference_banque', 'C3')->value('type_ecart'));
        $this->assertSame('montant_inattendu', Paiement::where('reference_banque', 'C4')->value('type_ecart'));
    }

    public function test_ecart_etudiant_sans_inscription(): void
    {
        $this->etudiant('T-009');

        $this->importer([$this->ligne(['matricule' => 'T-009'])]);

        $this->assertSame('sans_inscription', Paiement::firstOrFail()->type_ecart);
    }

    public function test_aucun_frais_defini_donne_un_montant_inattendu(): void
    {
        $this->frais->tranches()->delete();
        $this->frais->delete();

        $this->importer([$this->ligne()]);

        $this->assertSame('montant_inattendu', Paiement::firstOrFail()->type_ecart);
    }

    public function test_recu_sans_paiement(): void
    {
        $sans = Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-1']);
        $rejete = Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-2', 'statut' => 'rejete', 'motif_rejet' => 'Illisible']);
        $lie = Recu::create(['etudiant_id' => $this->etudiant->id, 'paiement_id' => $this->paiement()->id]);

        $this->assertEqualsCanonicalizing([$sans->id], Recu::sansPaiement()->pluck('id')->all());
    }

    // ---- Rapprochement manuel, réévaluation, annulation ----

    public function test_rapprochement_manuel_par_un_utilisateur_autorise(): void
    {
        $this->importer([$this->ligne(['matricule' => 'FAUTE', 'montant' => '123'])]); // écart « sans étudiant »
        $p = Paiement::firstOrFail();
        $user = $this->utilisateur('controle_recus');

        app(Rapprochement::class)->rapprocherManuellement($p, $this->etudiant, $user);

        $p->refresh();
        $this->assertSame('rapproche', $p->statut_rapprochement);
        $this->assertNull($p->type_ecart);
        $this->assertSame($user->id, $p->rapproche_par);
        $this->assertSame($this->etudiant->id, $p->etudiant_id);
        $this->assertSame(12300, app(\App\Services\SituationFinanciere::class)->pourInscription($this->inscription)['paye']);
    }

    public function test_rapprochement_manuel_impossible_sans_taux_ni_inscription(): void
    {
        $this->importer([$this->ligne(['devise' => 'CDF', 'montant' => '750000', 'date_paiement' => '15/09/2026'])]);
        $p = Paiement::firstOrFail();

        try {
            app(Rapprochement::class)->rapprocherManuellement($p, $this->etudiant, $this->utilisateur('controle_recus'));
            $this->fail('Le taux manquant doit bloquer.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('taux', $e->getMessage());
        }
        $this->assertSame('ecart', $p->fresh()->statut_rapprochement);

        $p2 = $this->paiement();
        $this->expectException(DomainException::class);
        app(Rapprochement::class)->rapprocherManuellement($p2, $this->etudiant('T-010'), $this->utilisateur('controle_recus'));
    }

    public function test_reevaluation_apres_saisie_du_taux(): void
    {
        $this->importer([$this->ligne(['devise' => 'CDF', 'montant' => '750000', 'date_paiement' => '15/09/2026'])]);
        TauxChange::create(['devise_source' => 'CDF', 'devise_cible' => 'USD', 'taux' => 0.0004, 'date_debut' => '2026-09-01', 'date_fin' => '2026-09-30']);

        $this->assertSame(1, app(Rapprochement::class)->reevaluerEcarts());
        $this->assertSame('rapproche', Paiement::firstOrFail()->statut_rapprochement);
    }

    public function test_annulation_avec_motif_obligatoire_et_sans_suppression(): void
    {
        $p = $this->paiement(['etudiant_id' => $this->etudiant->id]);

        try {
            app(Rapprochement::class)->annuler($p, '  ');
            $this->fail('Le motif est obligatoire.');
        } catch (DomainException) {
        }
        app(Rapprochement::class)->annuler($p, 'Saisi en double');

        $this->assertTrue($p->fresh()->estAnnule());
        $this->assertSame('Saisi en double', $p->fresh()->motif_annulation);

        $this->expectException(RuntimeException::class);
        $p->delete();
    }

    public function test_paiements_et_recus_ne_se_suppriment_pas(): void
    {
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id]);

        foreach ([$this->paiement(), $recu] as $m) {
            try {
                $m->delete();
                $this->fail('Suppression autorisée');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(1, Paiement::count());
        $this->assertSame(1, Recu::count());
    }

    // ---- Reçus : validation et rejet ----

    public function test_validation_d_un_recu(): void
    {
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id]);
        $user = $this->utilisateur('controle_recus');

        app(ValidationRecus::class)->valider($recu, $user);

        $recu->refresh();
        $this->assertSame('valide', $recu->statut);
        $this->assertSame($user->id, $recu->valide_par);
        $this->assertNotNull($recu->valide_le);
    }

    public function test_rejet_avec_motif_obligatoire(): void
    {
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id]);
        $user = $this->utilisateur('controle_recus');

        foreach (['', '   '] as $vide) {
            try {
                app(ValidationRecus::class)->rejeter($recu, $user, $vide);
                $this->fail('Motif obligatoire');
            } catch (DomainException $e) {
                $this->assertStringContainsString('motif', $e->getMessage());
            }
        }
        $this->assertSame('en_attente', $recu->fresh()->statut);

        app(ValidationRecus::class)->rejeter($recu, $user, 'Photo illisible');
        $this->assertSame('rejete', $recu->fresh()->statut);
        $this->assertSame('Photo illisible', $recu->fresh()->motif_rejet);
    }

    public function test_un_recu_deja_traite_ne_change_plus_et_les_autres_roles_ne_decident_pas(): void
    {
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id]);
        app(ValidationRecus::class)->valider($recu, $this->utilisateur('controle_recus'));

        foreach (['rejeter' => ['Trop tard'], 'valider' => []] as $methode => $args) {
            try {
                app(ValidationRecus::class)->$methode($recu, $this->utilisateur('controle_recus'), ...$args);
                $this->fail('Un reçu traité ne se rouvre pas');
            } catch (DomainException) {
            }
        }

        $autre = Recu::create(['etudiant_id' => $this->etudiant->id]);
        foreach (['scolarite', 'comite', 'chef_de_service', 'etudiant'] as $role) {
            try {
                app(ValidationRecus::class)->valider($autre, $this->utilisateur($role));
                $this->fail("{$role} ne doit pas valider");
            } catch (DomainException) {
            }
        }
        $this->assertSame('en_attente', $autre->fresh()->statut);
    }

    // ---- Journal ----

    public function test_chaque_modification_est_journalisee(): void
    {
        $p = $this->paiement(['etudiant_id' => $this->etudiant->id]);
        app(Rapprochement::class)->annuler($p, 'Erreur de saisie');
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id]);
        app(ValidationRecus::class)->rejeter($recu, $this->utilisateur('super_admin'), 'Illisible');
        $h = ImportBanque::create(['fichier' => 'f.csv']);

        $this->assertTrue(Activity::where('subject_type', Paiement::class)->where('subject_id', $p->id)->where('event', 'updated')->exists());
        $this->assertTrue(Activity::where('subject_type', Recu::class)->where('subject_id', $recu->id)->where('event', 'updated')->exists());
        $this->assertTrue(Activity::where('subject_type', ImportBanque::class)->where('subject_id', $h->id)->exists());
    }

    // ---- Écrans ----

    public function test_saisie_manuelle_d_un_paiement(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));

        Livewire::test(CreatePaiement::class)
            ->fillForm(['etudiant_id' => $this->etudiant->id, 'montant' => 400, 'devise' => 'USD', 'date_paiement' => '2026-11-05', 'reference_banque' => 'MAN-1'])
            ->call('create')->assertHasNoFormErrors();

        $p = Paiement::firstOrFail();
        $this->assertSame('saisie', $p->source);
        $this->assertSame('rapproche', $p->statut_rapprochement);

        Livewire::test(CreatePaiement::class)
            ->fillForm(['etudiant_id' => $this->etudiant->id, 'montant' => 400, 'devise' => 'USD', 'date_paiement' => '2026-11-05', 'reference_banque' => 'MAN-1'])
            ->call('create')->assertHasFormErrors(['reference_banque' => 'unique']);
        Livewire::test(CreatePaiement::class)->fillForm(['montant' => 0])->call('create')
            ->assertHasFormErrors(['etudiant_id' => 'required', 'montant' => 'min', 'devise' => 'required']);
    }

    public function test_ecrans_ecarts_filtres_et_actions(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $this->importer([
            $this->ligne(['matricule' => 'INCONNU', 'reference_banque' => 'A']),
            $this->ligne(['montant' => '123', 'reference_banque' => 'B']),
            $this->ligne(['reference_banque' => 'C']), // rapproché : pas dans les écarts
        ]);
        [$a, $b, $c] = [Paiement::where('reference_banque', 'A')->first(), Paiement::where('reference_banque', 'B')->first(), Paiement::where('reference_banque', 'C')->first()];

        Livewire::test(ListEcarts::class)
            ->assertCanSeeTableRecords([$a, $b])->assertCanNotSeeTableRecords([$c])
            ->filterTable('type_ecart', 'sans_etudiant')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
            ->removeTableFilters()
            ->callTableAction('rapprocher', $a, ['etudiant_id' => $this->etudiant->id])
            ->assertCanNotSeeTableRecords([$a])
            ->callTableAction('annuler', $b, ['motif' => 'Montant refusé'])
            ->assertCanNotSeeTableRecords([$b]);

        $this->assertSame('rapproche', $a->fresh()->statut_rapprochement);
        $this->assertTrue($b->fresh()->estAnnule());
    }

    public function test_annuler_sans_motif_est_refuse_a_l_ecran(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $p = $this->paiement();

        Livewire::test(ListPaiements::class)
            ->callTableAction('annuler', $p, ['motif' => ''])->assertHasTableActionErrors(['motif' => 'required']);
        $this->assertFalse($p->fresh()->estAnnule());
    }
}
