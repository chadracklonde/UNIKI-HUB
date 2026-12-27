<?php

namespace Tests\Feature;

use App\Imports\ImportEtudiants;
use App\Models\AnneeAcademique;
use App\Models\Auditoire;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Models\Parametre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/** Données fictives uniquement. */
class M1ImportTest extends TestCase
{
    use RefreshDatabase;

    private AnneeAcademique $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $f = Faculte::create(['nom' => 'Faculté fictive', 'sigle' => 'FF']);
        $dep = Departement::create(['faculte_id' => $f->id, 'nom' => 'Département fictif']);
        $dep2 = Departement::create(['faculte_id' => $f->id, 'nom' => 'Autre département']);
        Auditoire::create(['faculte_id' => $f->id, 'intitule' => 'Licence 1', 'niveau' => 'L1']);
        Auditoire::create(['faculte_id' => $f->id, 'departement_id' => $dep->id, 'intitule' => 'Licence 3', 'niveau' => 'L3']);
        Auditoire::create(['faculte_id' => $f->id, 'departement_id' => $dep2->id, 'intitule' => 'Licence 3', 'niveau' => 'L3']);
        $this->annee = AnneeAcademique::create(['libelle' => '2026-2027', 'debut' => '2026-10-01', 'fin' => '2027-07-31', 'en_cours' => true]);
    }

    private function ligne(array $surcharge = []): array
    {
        return array_merge([
            'matricule' => 'EX-0001', 'nom' => 'Exemple', 'postnom' => 'Un', 'prenom' => 'Étudiant', 'sexe' => 'F',
            'date_naissance' => '15/03/2005', 'lieu_naissance' => 'Kindu', 'province_origine' => 'Maniema',
            'telephone' => '', 'email' => '', 'faculte' => 'FF', 'departement' => '', 'auditoire' => 'Licence 1',
        ], $surcharge);
    }

    public function test_import_cree_l_etudiant_et_son_inscription(): void
    {
        $r = (new ImportEtudiants($this->annee))->traiter([$this->ligne()]);

        $this->assertSame(1, $r->crees);
        $e = Etudiant::firstOrFail();
        $this->assertSame('2005-03-15', $e->date_naissance->toDateString());
        $this->assertSame('Licence 1', $e->derniereInscription->auditoire->intitule);
    }

    public function test_les_doublons_sont_ignores_et_signales(): void
    {
        (new ImportEtudiants($this->annee))->traiter([$this->ligne()]);

        $r = (new ImportEtudiants($this->annee))->traiter([
            $this->ligne(),                                   // même matricule
            $this->ligne(['matricule' => 'EX-0099']),         // même identité, autre matricule
            $this->ligne(['matricule' => 'EX-0002', 'nom' => 'Autre']),
            $this->ligne(['matricule' => 'EX-0002', 'nom' => 'Autre', 'postnom' => 'X']), // matricule en double dans le fichier
        ]);

        $this->assertSame(1, $r->crees);
        $this->assertSame([2, 3, 5], array_keys($r->doublons));
        $this->assertSame(2, Etudiant::count());
    }

    public function test_les_lignes_en_erreur_n_empechent_pas_les_autres(): void
    {
        $r = (new ImportEtudiants($this->annee))->traiter([
            $this->ligne(['matricule' => 'EX-0001', 'nom' => '']),
            $this->ligne(['matricule' => 'EX-0002', 'sexe' => 'X']),
            $this->ligne(['matricule' => 'EX-0003', 'faculte' => 'Inconnue']),
            $this->ligne(['matricule' => 'EX-0004', 'auditoire' => 'Licence 9']),
            $this->ligne(['matricule' => 'EX-0005', 'date_naissance' => '32/13/2005']),
            $this->ligne(['matricule' => 'EX-0006', 'auditoire' => 'Licence 3']), // rattaché à des départements : refusé sans département
            $this->ligne(['matricule' => 'EX-0007', 'auditoire' => 'Licence 3', 'departement' => 'Département fictif']),
            $this->ligne(['matricule' => 'EX-0008', 'nom' => 'Valide', 'postnom' => 'Huit']),
        ]);

        $this->assertSame([2, 3, 4, 5, 6, 7], array_keys($r->erreurs));
        $this->assertStringContainsString('préciser le département', $r->erreurs[7]);
        $this->assertSame(2, $r->crees);
        $this->assertSame(['EX-0007', 'EX-0008'], Etudiant::orderBy('id')->pluck('matricule')->all());
    }

    public function test_matricule_genere_si_absent_et_format_defini(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        Parametre::where('cle', 'matricule_etudiant_format')->update(['valeur' => '{SIGLE}-{ANNEE}-{SEQ:3}']);

        $r = (new ImportEtudiants($this->annee))->traiter([$this->ligne(['matricule' => '']), $this->ligne(['matricule' => '', 'nom' => 'Autre'])]);

        $this->assertSame(2, $r->crees);
        $this->assertSame(['FF-2026-001', 'FF-2026-002'], Etudiant::orderBy('id')->pluck('matricule')->all());
    }

    public function test_sans_format_ni_matricule_la_ligne_est_refusee(): void
    {
        $r = (new ImportEtudiants($this->annee))->traiter([$this->ligne(['matricule' => ''])]);

        $this->assertSame(0, $r->crees);
        $this->assertStringContainsString('Matricule manquant', $r->erreurs[2]);
        $this->assertSame(0, Etudiant::count());
    }

    public function test_lecture_d_un_vrai_fichier_excel(): void
    {
        Storage::fake('local');
        $lignes = [array_keys($this->ligne()), array_values($this->ligne()), array_values($this->ligne(['matricule' => 'EX-0002', 'nom' => 'Deux']))];
        Excel::store(new class($lignes) implements FromArray
        {
            public function __construct(private array $l) {}

            public function array(): array
            {
                return $this->l;
            }
        }, 'liste.xlsx', 'local');

        $import = new ImportEtudiants($this->annee);
        Excel::import($import, Storage::disk('local')->path('liste.xlsx'));

        $this->assertSame(2, $import->crees);
        $this->assertSame([], $import->erreurs);
    }

    public function test_l_action_d_import_de_la_liste_fonctionne_et_supprime_le_fichier(): void
    {
        Storage::fake('local');
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $u = \App\Models\User::factory()->create();
        $u->assignRole('scolarite');
        $this->actingAs($u);

        $csv = implode("\n", [
            implode(',', array_keys($this->ligne())),
            implode(',', array_values($this->ligne())),
            implode(',', array_values($this->ligne(['matricule' => 'EX-0001']))), // doublon
        ]);

        Livewire::test(\App\Filament\Resources\Etudiants\Pages\ListEtudiants::class)
            ->callAction('importer', [
                'annee_academique_id' => $this->annee->id,
                'fichier' => UploadedFile::fake()->createWithContent('liste.csv', $csv),
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, Etudiant::count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports-temporaires'));
    }
}
