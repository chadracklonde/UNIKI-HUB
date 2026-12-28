<?php

namespace Tests\Feature;

use App\Exports\ExportTableauDeBord;
use App\Filament\Pages\TableauDeBordPage;
use App\Filament\Widgets\ChiffresClesWidget;
use App\Filament\Widgets\EvolutionRecouvrementChart;
use App\Filament\Widgets\RecouvrementParFaculteChart;
use App\Filament\Widgets\TableauxWidget;
use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\CategoriePersonnel;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Models\Frais;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\Personnel;
use App\Models\Service;
use App\Models\StatutPersonnel;
use App\Models\TauxChange;
use App\Models\User;
use App\Services\SituationFinanciere;
use App\Services\TableauDeBord;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as TypeExcel;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Tableau de bord du Comité (M5). Données fictives uniquement. */
class M5TableauDeBordTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    private Faculte $fac2;
    private Faculte $fac3;
    private Auditoire $aud2;
    private Auditoire $aud3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres(); // faculté FF, année 2026-2027, frais 400/300/300 USD, taux CDF→USD 0,0004 dès le 01/10/2026
    }

    private function service(): TableauDeBord
    {
        return app(TableauDeBord::class);
    }

    /** Trois facultés : USD (FF), USD en 2 tranches (F2), CDF (F3), plus un frais connexe de 50 USD pour tous. */
    private function jeuVarie(): void
    {
        $this->fac2 = Faculte::create(['nom' => 'Faculté deux', 'sigle' => 'F2']);
        $this->fac3 = Faculte::create(['nom' => 'Faculté trois', 'sigle' => 'F3']);
        $this->aud2 = Auditoire::create(['faculte_id' => $this->fac2->id, 'intitule' => 'Licence 1', 'niveau' => 'L1']);
        $this->aud3 = Auditoire::create(['faculte_id' => $this->fac3->id, 'intitule' => 'Licence 1', 'niveau' => 'L1']);
        $this->fraisPour($this->annee, $this->aud2, [250, 250]);
        $this->fraisPour($this->annee, $this->aud3, [600000, 400000], 'CDF'); // 400 USD + 160 USD ... au taux 0,0004 : 240 + 160
        $this->connexe('Carte', 50);
    }

    private function eleve(string $matricule, Auditoire $a, ?string $statut = null, ?AnneeAcademique $annee = null): Etudiant
    {
        $e = $this->etudiant($matricule);
        if ($statut) {
            $e->update(['statut' => $statut]);
        }
        $i = $this->inscrire($e, $annee ?? $this->annee, $a);
        if ($statut) {
            $i->update(['statut' => $statut]);
        }

        return $e;
    }

    private function paye(Etudiant $e, float $montant, string $devise = 'USD', string $date = '2026-11-01', array $extra = []): Paiement
    {
        return Paiement::create($extra + [
            'etudiant_id' => $e->id, 'annee_academique_id' => $this->annee->id, 'montant' => $montant, 'devise' => $devise,
            'date_paiement' => $date, 'source' => 'saisie', 'statut_rapprochement' => 'rapproche',
        ]);
    }

    // ---- F5.1 Effectifs étudiants ----

    /** Décision de Chadrack : l'effectif ne compte que les inscrits (statut « inscrit » de l'inscription), archivés exclus. */
    public function test_effectif_etudiants_ne_compte_que_les_inscrits_non_archives(): void
    {
        $this->jeuVarie();
        $this->eleve('A1', $this->auditoire); // l'étudiant de base T-001 est déjà inscrit en FF
        $this->eleve('A2', $this->auditoire, 'abandon');
        $this->eleve('A3', $this->auditoire, 'non_reinscrit');
        $this->eleve('B1', $this->aud2, 'diplome');
        $this->eleve('B3', $this->aud2);
        $archive = $this->eleve('B2', $this->aud2);
        $archive->delete();
        $ancienne = AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31']);
        $this->inscrire($this->etudiant('C1'), $ancienne, $this->aud3);

        $r = $this->service()->effectifsEtudiants($this->annee);

        $this->assertSame(3, $r['total']);
        $this->assertArrayNotHasKey('statuts', $r); // plus de répartition par statut
        $parFaculte = collect($r['facultes'])->keyBy('faculte');
        $this->assertSame(2, $parFaculte['Faculté fictive']['total']); // T-001 et A1 ; abandon et non réinscrit exclus
        $this->assertSame(1, $parFaculte['Faculté deux']['total']);    // B3 ; diplômé et archivé exclus
        $this->assertSame(0, $parFaculte['Faculté trois']['total']);
        $this->assertSame(1, $this->service()->effectifsEtudiants($ancienne)['total']);
        $this->assertSame(3, collect($this->service()->evolution())->firstWhere('annee', '2026-2027')['etudiants']);
    }

    /** Décision déléguée à Claude : diplômés, abandons et non réinscrits restent dans l'attendu du recouvrement (hors effectif). */
    public function test_diplomes_et_abandons_restent_dans_l_attendu_du_recouvrement(): void
    {
        $avant = $this->service()->recouvrement($this->annee)['total'];
        $this->eleve('DIP', $this->auditoire, 'diplome');
        $this->eleve('ABN', $this->auditoire, 'abandon');
        $apres = $this->service()->recouvrement($this->annee)['total'];

        $this->assertSame($avant['attendu'] * 3, $apres['attendu']);   // trois inscriptions de 1 000 USD
        $this->assertSame(3, $apres['inscriptions']);
        $this->assertSame(1, $this->service()->effectifsEtudiants($this->annee)['total']); // l'effectif, lui, ne compte que les inscrits
    }

    /** Décision de Chadrack : les paiements des archivés comptent ; leurs inscriptions restent dans l'attendu et le perçu. */
    public function test_les_archives_comptent_dans_le_recouvrement_mais_pas_dans_l_effectif(): void
    {
        $archive = $this->eleve('ARCH', $this->auditoire);
        $this->paye($archive, 300);
        $avant = $this->service()->recouvrement($this->annee)['total'];
        $effectifAvant = $this->service()->effectifsEtudiants($this->annee)['total'];

        $archive->delete();
        $apres = $this->service()->recouvrement($this->annee)['total'];

        $this->assertSame($avant, $apres);                                  // rien ne bouge au recouvrement
        $this->assertSame(200000, $apres['attendu']);                       // 2 inscriptions × 1 000 USD
        $this->assertSame(30000, $apres['paye']);
        $this->assertSame(15.0, $apres['taux']);                            // (attendu − reste) ÷ attendu = 300 ÷ 2 000
        $this->assertSame($effectifAvant - 1, $this->service()->effectifsEtudiants($this->annee)['total']);
    }

    // ---- F5.1 Personnel ----

    private function fichePersonnel(string $matricule, CategoriePersonnel $cat, ?Service $service = null, ?Faculte $faculte = null, ?StatutPersonnel $statut = null): Personnel
    {
        return Personnel::create([
            'matricule' => $matricule, 'nom' => 'Nom'.$matricule, 'sexe' => 'M', 'categorie_personnel_id' => $cat->id,
            'service_id' => $service?->id, 'faculte_id' => $faculte?->id, 'statut_personnel_id' => $statut?->id,
        ]);
    }

    public function test_effectifs_du_personnel_par_groupe_categorie_service_faculte_statut(): void
    {
        $ens = CategoriePersonnel::create(['libelle' => 'Enseignant fictif', 'prefixe_matricule' => 'ENS', 'groupe' => 'scientifique']);
        $adm = CategoriePersonnel::create(['libelle' => 'Agent fictif', 'prefixe_matricule' => 'ADM', 'groupe' => 'administratif']);
        $s1 = Service::create(['nom' => 'Service un']);
        Service::create(['nom' => 'Service vide']);
        $perm = StatutPersonnel::create(['libelle' => 'Permanent']);
        $this->fichePersonnel('P1', $ens, null, $this->faculte, $perm);
        $this->fichePersonnel('P2', $ens, null, $this->faculte, $perm);
        $this->fichePersonnel('P3', $adm, $s1, null, null);
        $this->fichePersonnel('P4', $adm, $s1, null, $perm)->delete(); // archivé : exclu

        $p = $this->service()->effectifsPersonnel();

        $this->assertSame(3, $p['total']);
        $this->assertSame(['scientifique' => 2, 'administratif' => 1], collect($p['groupes'])->pluck('effectif', 'cle')->all());
        $this->assertEquals(['Enseignant fictif' => 2, 'Agent fictif' => 1], collect($p['categories'])->pluck('effectif', 'libelle')->all());
        $service = collect($p['par_service'])->keyBy('libelle');
        $this->assertSame(1, $service['Service un']['total']);
        $this->assertSame(['scientifique' => 0, 'administratif' => 1], $service['Service un']['groupes']);
        $this->assertSame(0, $service['Service vide']['total']);
        $this->assertSame(2, $service['Non renseigné']['total']);
        $this->assertSame(2, collect($p['par_faculte'])->keyBy('libelle')['Faculté fictive']['total']);
        $statut = collect($p['par_statut'])->keyBy('libelle');
        $this->assertSame(2, $statut['Permanent']['total']);
        $this->assertSame(1, $statut['Non renseigné']['total']);
    }

    public function test_une_categorie_ajoutee_a_la_volee_est_prise_en_compte(): void
    {
        $ens = CategoriePersonnel::create(['libelle' => 'Enseignant fictif', 'prefixe_matricule' => 'ENS', 'groupe' => 'scientifique']);
        $this->fichePersonnel('P1', $ens);
        $this->assertSame(1, $this->service()->effectifsPersonnel()['total']);

        $nouvelle = CategoriePersonnel::create(['libelle' => 'Chercheur invité', 'prefixe_matricule' => 'CHI', 'groupe' => 'scientifique']);
        $this->fichePersonnel('P2', $nouvelle);
        $this->fichePersonnel('P3', $nouvelle);

        $p = $this->service()->effectifsPersonnel();
        $this->assertSame(3, $p['total']);
        $this->assertSame(3, collect($p['groupes'])->firstWhere('cle', 'scientifique')['effectif']);
        $this->assertSame(2, collect($p['categories'])->firstWhere('libelle', 'Chercheur invité')['effectif']);
    }

    // ---- F5.2 Recouvrement : cohérence avec SituationFinanciere ----

    private function chargerPaiementsVaries(): void
    {
        $s1 = $this->etudiant;                                  // FF : 1000 + 50 = 1050 attendu
        $s2 = $this->eleve('S2', $this->auditoire);             // FF
        $s3 = $this->eleve('S3', $this->aud2);                  // F2 : 500 + 50 = 550
        $s4 = $this->eleve('S4', $this->aud3);                  // F3 : 600 + 50 = 650 (CDF 1 000 000 × 0,0004 = 400… voir fraisPour)
        $s5 = $this->eleve('S5', $this->aud3);
        $archive = $this->eleve('S6', $this->auditoire);

        $this->paye($s1, 400);
        $this->paye($s1, 1250000, 'CDF');                       // 500 USD
        $this->paye($s2, 100);
        $this->paye($s3, 600);                                  // excédent de 50
        $this->paye($s4, 500000, 'CDF');                        // 200 USD
        $this->paye($s5, 300000, 'CDF', '2026-09-01');          // rapproché mais aucun taux à cette date : exclu et signalé
        $this->paye($s1, 77, 'USD', '2026-11-02', ['statut_rapprochement' => 'ecart', 'type_ecart' => 'sans_inscription']);
        $this->paye($s2, 90000, 'CDF', '2026-09-01', ['statut_rapprochement' => 'ecart', 'type_ecart' => 'taux_manquant']);
        $this->paye($s2, 5, 'USD', '2026-11-03', ['statut_rapprochement' => 'non_rapproche']);
        $this->paye($s2, 999, 'USD', '2026-11-04', ['annule_le' => now(), 'motif_annulation' => 'test']);
        $this->paye($archive, 300);
        $archive->delete();
    }

    public function test_le_recouvrement_du_tableau_de_bord_est_la_somme_de_la_situation_financiere(): void
    {
        $this->jeuVarie();
        $this->chargerPaiementsVaries();

        $attendus = ['attendu' => 0, 'paye' => 0, 'reste' => 0, 'excedent' => 0];
        $parFaculte = [];
        $finance = app(SituationFinanciere::class);
        foreach (Inscription::where('annee_academique_id', $this->annee->id)->with('auditoire')->get() as $i) {
            $s = $finance->pourInscription($i);
            foreach ($attendus as $k => $_) {
                $attendus[$k] += $s[$k];
                $parFaculte[$i->auditoire->faculte_id][$k] = ($parFaculte[$i->auditoire->faculte_id][$k] ?? 0) + $s[$k];
            }
        }

        $r = $this->service()->recouvrement($this->annee);

        foreach ($attendus as $k => $v) {
            $this->assertSame($v, $r['total'][$k], "total $k");
        }
        $this->assertGreaterThan(0, $r['total']['attendu']);
        foreach ($r['facultes'] as $f) {
            foreach (['attendu', 'paye', 'reste', 'excedent'] as $k) {
                $this->assertSame($parFaculte[$f['faculte_id']][$k] ?? 0, $f[$k], "{$f['faculte']} $k");
            }
        }
        // Le calcul en lot donne, inscription par inscription, exactement le résultat du calcul individuel.
        foreach ($finance->pourAnnee($this->annee) as $lot) {
            $seul = $finance->pourInscription($lot['inscription']);
            foreach (['attendu', 'paye', 'reste', 'excedent', 'tranches_payees'] as $k) {
                $this->assertSame($seul[$k], $lot[$k]);
            }
        }
        // Valeurs de référence calculées à la main pour F2 : 500 + 50 attendus, 600 perçus, excédent 50.
        $f2 = collect($r['facultes'])->firstWhere('sigle', 'F2');
        $this->assertSame([55000, 60000, 0, 5000, 100.0], [$f2['attendu'], $f2['paye'], $f2['reste'], $f2['excedent'], $f2['taux']]);
    }

    /** H : le tableau de bord, pourAnnee et pourInscription restent la même source de vérité, décisions comprises. */
    public function test_coherence_tableau_de_bord_et_situation_financiere_avec_toutes_les_decisions(): void
    {
        $this->jeuVarie();
        $dep = \App\Models\Departement::create(['faculte_id' => $this->fac2->id, 'nom' => 'Département fictif']);
        $audDep = Auditoire::create(['faculte_id' => $this->fac2->id, 'departement_id' => $dep->id, 'intitule' => 'Licence 2', 'niveau' => 'L2']);
        $this->fraisPour($this->annee, $audDep, [100, 100]);
        $this->connexe('Stage département', 30, ['faculte_id' => $this->fac2->id, 'departement_id' => $dep->id]);

        $a = $this->eleve('H1', $audDep);                     // frais 200 + carte 50 + stage 30
        $b = $this->eleve('H2', $this->aud2);                 // pas de stage (autre département)
        $c = $this->eleve('H3', $this->aud3);                 // CDF
        $d = $this->eleve('H4', $this->auditoire);
        $this->paye($a, 37.5);                                // partiel, montant quelconque
        $this->paye($a, 900);                                 // excédent
        $this->paye($b, 123.45);
        $this->paye($c, 777777, 'CDF');
        $this->paye($d, 1);
        $archive = $this->eleve('H5', $this->auditoire);
        $this->paye($archive, 250);
        $archive->delete();

        $finance = app(SituationFinanciere::class);
        $this->assertContains('Stage département', array_column($finance->pourInscription(Inscription::where('etudiant_id', $a->id)->firstOrFail())['connexes'], 'libelle'));
        $this->assertNotContains('Stage département', array_column($finance->pourInscription(Inscription::where('etudiant_id', $b->id)->firstOrFail())['connexes'], 'libelle'));

        $somme = ['attendu' => 0, 'paye' => 0, 'reste' => 0, 'excedent' => 0];
        $lot = $finance->pourAnnee($this->annee);
        $this->assertSame(Inscription::where('annee_academique_id', $this->annee->id)->count(), $lot->count()); // archivés compris
        foreach ($lot as $r) {
            $seul = $finance->pourInscription($r['inscription']);
            foreach (['attendu', 'paye', 'reste', 'excedent', 'tranches_payees', 'tranches_total'] as $k) {
                $this->assertSame($seul[$k], $r[$k], $k);
            }
            $this->assertSame(array_column($seul['tranches'], 'paye'), array_column($r['tranches'], 'paye'));
            foreach ($somme as $k => $_) {
                $somme[$k] += $seul[$k];
            }
        }
        $total = $this->service()->recouvrement($this->annee)['total'];
        foreach ($somme as $k => $v) {
            $this->assertSame($v, $total[$k], "tableau de bord $k");
        }
        $this->assertSame(round(($total['attendu'] - $total['reste']) / $total['attendu'] * 100, 1), $total['taux']);
    }

    public function test_les_paiements_non_comptabilises_sont_signales(): void
    {
        $this->jeuVarie();
        $this->chargerPaiementsVaries();

        $nc = $this->service()->recouvrement($this->annee)['non_comptabilise'];

        $this->assertSame(2, $nc['ecarts']);
        $this->assertSame(7700, $nc['ecarts_montant']);        // seul l'écart en USD est convertible
        $this->assertSame(1, $nc['ecarts_sans_taux']);
        $this->assertSame(1, $nc['non_rapproches']);
        $this->assertSame(1, $nc['sans_taux']);                // le paiement rapproché de S5
        $this->assertSame(1, $nc['etudiants_archives']);
        $this->assertSame(0, $nc['frais_sans_taux']);
    }

    public function test_frais_en_cdf_sans_taux_au_debut_de_l_annee_sont_signales(): void
    {
        $this->jeuVarie();
        TauxChange::query()->delete();
        $this->eleve('S4', $this->aud3);

        $nc = $this->service()->recouvrement($this->annee)['non_comptabilise'];

        $this->assertSame(1, $nc['frais_sans_taux']);
    }

    // ---- F5.3 Évolution ----

    public function test_evolution_par_annee_academique(): void
    {
        $this->jeuVarie();
        $this->paye($this->etudiant, 400);
        $this->eleve('X1', $this->aud2);
        $avant = AnneeAcademique::create(['libelle' => '2025-2026', 'debut' => '2025-10-01', 'fin' => '2026-07-31']);
        $this->fraisPour($avant, $this->auditoire, [200, 200]);
        $ancien = $this->etudiant('OLD');
        $this->inscrire($ancien, $avant, $this->auditoire);
        Paiement::create(['etudiant_id' => $ancien->id, 'annee_academique_id' => $avant->id, 'montant' => 100, 'devise' => 'USD', 'date_paiement' => '2025-11-01', 'source' => 'saisie', 'statut_rapprochement' => 'rapproche']);

        $e = $this->service()->evolution();

        $this->assertSame(['2025-2026', '2026-2027'], array_column($e, 'annee'));
        $this->assertSame([1, 2], array_column($e, 'etudiants'));
        $this->assertSame([40000, 10000, 30000, 25.0], [$e[0]['attendu'], $e[0]['paye'], $e[0]['reste'], $e[0]['taux']]);
        $this->assertSame(40000, $e[1]['paye']);
    }

    // ---- Base vide ----

    private function viderLesAnnees(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['paiements', 'inscriptions', 'tranches', 'frais_connexes', 'frais', 'annees_academiques'] as $table) {
            DB::table($table)->delete();
        }
        Schema::enableForeignKeyConstraints();
    }

    public function test_base_vide_zeros_sans_division_par_zero(): void
    {
        $this->viderLesAnnees(); // aucune année
        $d = $this->service()->instantane(null);

        $this->assertSame(0, $d['etudiants']['total']);
        $this->assertSame([], $d['evolution']);
        $this->assertSame(0, $d['recouvrement']['total']['attendu']);
        $this->assertNull($d['recouvrement']['total']['taux']);
        $this->assertSame(0, $d['recouvrement']['non_comptabilise']['ecarts']);
        $this->assertNull($this->service()->anneeParDefaut());
    }

    public function test_annee_sans_aucune_donnee(): void
    {
        $vide = AnneeAcademique::create(['libelle' => '2030-2031', 'debut' => '2030-10-01', 'fin' => '2031-07-31']);
        $r = $this->service()->recouvrement($vide);

        $this->assertSame(0, $r['total']['inscriptions']);
        $this->assertNull($r['total']['taux']);
        $this->assertNull(collect($r['facultes'])->firstWhere('sigle', 'FF')['taux']);
    }

    public function test_la_page_s_affiche_avec_une_base_vide_pour_le_comite(): void
    {
        $this->viderLesAnnees();
        $this->actingAs($this->utilisateur('comite'));

        $this->get('/admin')->assertOk()->assertSee('Tableau de bord du Comité');
        Livewire::test(ChiffresClesWidget::class)->assertOk();
        Livewire::test(TableauxWidget::class)->assertOk()->assertSee('Aucune année');
    }

    // ---- Exports ----

    public function test_export_excel_contient_les_feuilles_et_les_chiffres(): void
    {
        $this->jeuVarie();
        $this->chargerPaiementsVaries();
        $this->actingAs($this->utilisateur('comite'));
        Excel::fake();

        Livewire::test(TableauDeBordPage::class, [])->set('filters.annee', $this->annee->id)->callAction('exporter_excel')->assertHasNoActionErrors();

        Excel::assertDownloaded('tableau-de-bord-2026-2027-'.now()->format('Y-m-d').'.xlsx', function (ExportTableauDeBord $export) {
            $titres = array_map(fn ($f) => $f->title(), $export->sheets());

            return in_array('Recouvrement', $titres) && in_array('Évolution', $titres) && count($titres) === 8;
        });
    }

    public function test_export_excel_reel_neutralise_les_formules_et_n_expose_que_des_totaux(): void
    {
        $this->jeuVarie();
        $this->chargerPaiementsVaries();
        Faculte::create(['nom' => '=HYPERLINK("http://x","clic")', 'sigle' => '=X']);
        $contenu = Excel::raw(new ExportTableauDeBord($this->service()->instantane($this->annee)), TypeExcel::XLSX);
        $chemin = tempnam(sys_get_temp_dir(), 'tdb').'.xlsx';
        file_put_contents($chemin, $contenu);
        $classeur = IOFactory::load($chemin);
        @unlink($chemin);

        $feuille = $classeur->getSheetByName('Recouvrement');
        $this->assertNotNull($feuille);
        $noms = array_column($feuille->toArray(), 0);
        $this->assertContains("'=HYPERLINK(\"http://x\",\"clic\")", $noms);
        foreach ($classeur->getAllSheets() as $f) {
            foreach ($f->toArray() as $ligne) {
                foreach ($ligne as $cellule) {
                    $this->assertFalse(is_string($cellule) && str_starts_with($cellule, '='), 'formule non neutralisée');
                    $this->assertStringNotContainsString('NomS2', (string) $cellule); // aucun nom d'étudiant
                }
            }
        }
        $synthese = collect($classeur->getSheetByName('Synthèse')->toArray())->pluck(1, 0);
        $this->assertSame('2026-2027', $synthese['Année académique']);
        $this->assertEquals(7700 / 100, $synthese['Montant des écarts convertibles (USD)']);
    }

    public function test_export_pdf_est_genere(): void
    {
        $this->jeuVarie();
        $this->chargerPaiementsVaries();
        $this->actingAs($this->utilisateur('comite'));

        Livewire::test(TableauDeBordPage::class)->set('filters.annee', $this->annee->id)
            ->callAction('exporter_pdf')->assertHasNoActionErrors()
            ->assertFileDownloaded('tableau-de-bord-2026-2027-'.now()->format('Y-m-d').'.pdf');

        $html = view('exports.tableau-de-bord', ['d' => $this->service()->instantane($this->annee)])->render();
        $this->assertStringContainsString('2026-2027', $html);
        $this->assertStringContainsString('Faculté deux', $html);
        $this->assertStringContainsString('#0D1C9E', $html);
        $this->assertStringNotContainsString('NomS2', $html);
        $this->assertStringStartsWith('%PDF', Pdf::loadHTML($html)->output());
    }

    // ---- Accès par rôle ----

    public function test_seuls_comite_et_super_admin_voient_les_chiffres_et_les_exports(): void
    {
        $this->jeuVarie();
        foreach (['comite', 'super_admin', 'service_numerique'] as $role) {
            $this->actingAs($this->utilisateur($role))->get('/admin')->assertOk()->assertSee('Tableau de bord du Comité');
            Livewire::test(TableauDeBordPage::class)->assertActionVisible('exporter_excel')->assertActionVisible('exporter_pdf')->assertOk();
        }
    }

    public function test_les_autres_roles_n_ont_ni_tableau_de_bord_ni_exports(): void
    {
        foreach (['scolarite', 'controle_recus', 'chef_de_service'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $this->get('/admin')->assertOk()->assertDontSee('Tableau de bord du Comité')->assertDontSee('Chiffres détaillés');
            Livewire::test(TableauDeBordPage::class)->assertActionDoesNotExist('exporter_excel')->assertActionDoesNotExist('exporter_pdf');
            $this->assertFalse(ChiffresClesWidget::canView());
            $this->assertFalse(RecouvrementParFaculteChart::canView());
            $this->assertFalse(EvolutionRecouvrementChart::canView());
            $this->assertFalse(TableauxWidget::canView());
        }
        foreach (['etudiant', 'personnel'] as $role) {
            $this->actingAs($this->utilisateur($role))->get('/admin')->assertForbidden();
        }
    }

    public function test_un_compte_desactive_ou_non_authentifie_est_refuse(): void
    {
        auth()->logout();
        $this->get('/admin')->assertRedirect();
        $inactif = $this->utilisateur('comite');
        $inactif->update(['actif' => false]);
        $this->assertFalse($inactif->peutVoirLeTableauDeBord());
    }

    public function test_le_menu_du_comite_ne_montre_que_le_permis(): void
    {
        $this->actingAs($this->utilisateur('comite'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $libelles = collect(Filament::getNavigation())->flatMap(fn ($g) => collect($g->getItems())->map(fn ($i) => $i->getLabel()))->all();

        $this->assertEqualsCanonicalizing(['Tableau de bord', 'Personnel'], $libelles);
    }

    public function test_les_widgets_affichent_les_valeurs_en_texte(): void
    {
        $this->jeuVarie();
        $this->chargerPaiementsVaries();
        $this->actingAs($this->utilisateur('comite'));

        Livewire::test(ChiffresClesWidget::class, ['pageFilters' => ['annee' => $this->annee->id]])->assertSee('Taux de recouvrement')->assertSee('2026-2027');
        Livewire::test(TableauxWidget::class, ['pageFilters' => ['annee' => $this->annee->id]])->assertSee('Faculté deux')->assertSee('550,00 USD')->assertSee('Non comptabilisé');
        Livewire::test(RecouvrementParFaculteChart::class, ['pageFilters' => ['annee' => $this->annee->id]])->assertSee('Faculté deux');
    }
}
