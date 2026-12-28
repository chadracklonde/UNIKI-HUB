<?php

namespace Tests\Feature;

use App\Exports\ModeleImportPersonnel;
use App\Filament\Resources\Personnels\Pages\ListPersonnels;
use App\Imports\ImportPersonnel;
use App\Models\CategoriePersonnel;
use App\Models\Faculte;
use App\Models\Parametre;
use App\Models\Personnel;
use App\Models\Service;
use App\Models\StatutPersonnel;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Données fictives uniquement. */
class M2ImportPersonnelTest extends TestCase
{
    use RefreshDatabase;

    private CategoriePersonnel $enseignant;
    private Service $service;
    private Faculte $faculte;
    private StatutPersonnel $statut;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->enseignant = CategoriePersonnel::create(['libelle' => 'Enseignant fictif', 'prefixe_matricule' => 'ENS', 'groupe' => 'scientifique']);
        $this->service = Service::create(['nom' => 'Service fictif A', 'sigle' => 'SFA']);
        $this->faculte = Faculte::create(['nom' => 'Faculté fictive', 'sigle' => 'FF']);
        $this->statut = StatutPersonnel::create(['libelle' => 'Statut fictif']);
    }

    private function ligne(array $surcharge = []): array
    {
        return array_merge([
            'matricule' => 'EX-0001', 'nom' => 'Exemple', 'postnom' => 'Un', 'prenom' => 'Agent', 'sexe' => 'F',
            'date_naissance' => '15/03/1980', 'telephone' => '', 'email' => '', 'categorie' => 'Enseignant fictif',
            'grade' => 'Grade fictif', 'fonction' => 'Fonction fictive', 'statut' => 'Statut fictif',
            'date_entree' => '01/10/2015', 'service' => 'Service fictif A', 'faculte' => '',
        ], $surcharge);
    }

    private function importer(array $lignes, int $max = ImportPersonnel::MAX_LIGNES): ImportPersonnel
    {
        return (new ImportPersonnel($max))->traiter($lignes);
    }

    private function utilisateur(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    private function fichierXlsx(array $lignes, string $nom = 'liste.xlsx'): string
    {
        Storage::fake('local');
        Excel::store(new class($lignes) implements FromArray
        {
            public function __construct(private array $l) {}

            public function array(): array
            {
                return $this->l;
            }
        }, $nom, 'local');

        return Storage::disk('local')->path($nom);
    }

    public function test_import_reussi_cree_la_fiche_avec_tous_les_champs(): void
    {
        $r = $this->importer([$this->ligne()]);

        $this->assertSame(1, $r->crees);
        $this->assertSame([], $r->erreurs);
        $p = Personnel::firstOrFail();
        $this->assertSame('EX-0001', $p->matricule);
        $this->assertSame('F', $p->sexe);
        $this->assertSame('1980-03-15', $p->date_naissance->toDateString());
        $this->assertSame('2015-10-01', $p->date_entree->toDateString());
        $this->assertSame($this->enseignant->id, $p->categorie_personnel_id);
        $this->assertSame($this->statut->id, $p->statut_personnel_id);
        $this->assertSame($this->service->id, $p->service_id);
        $this->assertNull($p->faculte_id);
        $this->assertSame('Fonction fictive', $p->fonction);
    }

    public function test_les_references_se_retrouvent_par_nom_sigle_ou_prefixe_sans_casse_ni_accents(): void
    {
        $r = $this->importer([
            $this->ligne(['matricule' => 'A1', 'categorie' => 'ENS', 'service' => 'sfa', 'faculte' => 'FACULTE FICTIVE']),
            $this->ligne(['matricule' => 'A2', 'nom' => 'Autre', 'categorie' => 'enseignant FICTIF', 'service' => '', 'faculte' => 'ff', 'statut' => 'STATUT FICTIF']),
        ]);

        $this->assertSame(2, $r->crees, json_encode($r->erreurs));
        $this->assertSame($this->faculte->id, Personnel::where('matricule', 'A2')->value('faculte_id'));
    }

    public function test_matricule_fourni_genere_ou_absent_sans_format(): void
    {
        // Sans format : une ligne sans matricule est refusée, celle avec matricule passe.
        $r = $this->importer([$this->ligne(['matricule' => '']), $this->ligne(['matricule' => 'EX-0002', 'nom' => 'Deux'])]);
        $this->assertSame(1, $r->crees);
        $this->assertStringContainsString('Matricule manquant', $r->erreurs[2]);
        $this->assertSame(['EX-0002'], Personnel::pluck('matricule')->all());

        // Avec un format : le matricule est généré (préfixe de la catégorie, année d'entrée), le fourni est conservé.
        Parametre::where('cle', 'matricule_personnel_format')->update(['valeur' => '{PREFIXE}/{ANNEE}/{SEQ:3}']);
        $r = $this->importer([
            $this->ligne(['matricule' => '', 'nom' => 'Trois']),
            $this->ligne(['matricule' => '', 'nom' => 'Quatre']),
            $this->ligne(['matricule' => 'LIBRE-9', 'nom' => 'Cinq']),
        ]);
        $this->assertSame(3, $r->crees);
        $this->assertEqualsCanonicalizing(['EX-0002', 'ENS/2015/001', 'ENS/2015/002', 'LIBRE-9'], Personnel::pluck('matricule')->all());
    }

    public function test_les_doublons_sont_ignores_et_signales_sans_rien_ecraser(): void
    {
        $this->importer([$this->ligne()]);
        $avant = Personnel::firstOrFail()->toArray();

        $r = $this->importer([
            $this->ligne(['fonction' => 'Écrasement tenté']),                                   // même matricule
            $this->ligne(['matricule' => 'EX-0099', 'nom' => 'EXEMPLE', 'prenom' => 'agent']),  // même identité (casse)
            $this->ligne(['matricule' => 'EX-0002', 'nom' => 'Autre']),
            $this->ligne(['matricule' => 'EX-0002', 'nom' => 'Autre', 'postnom' => 'X']),       // matricule en double dans le fichier
            $this->ligne(['matricule' => 'EX-0003', 'nom' => 'Autre']),                         // identité en double dans le fichier
        ]);

        $this->assertSame(1, $r->crees);
        $this->assertSame([2, 3, 5, 6], array_keys($r->doublons));
        $this->assertSame(2, Personnel::count());
        $this->assertSame($avant, Personnel::where('matricule', 'EX-0001')->firstOrFail()->toArray());
    }

    public function test_un_matricule_archive_reste_un_doublon(): void
    {
        $this->importer([$this->ligne()]);
        Personnel::firstOrFail()->delete();

        $r = $this->importer([$this->ligne(), $this->ligne(['matricule' => 'EX-0005'])]);

        $this->assertSame(0, $r->crees);
        $this->assertSame([2, 3], array_keys($r->doublons));
    }

    public function test_valeurs_de_parametrage_inconnues_inactives_ou_ambigues_sont_des_erreurs_sans_creation(): void
    {
        CategoriePersonnel::create(['libelle' => 'Ancienne catégorie', 'prefixe_matricule' => 'ANC', 'groupe' => 'administratif', 'actif' => false]);
        Service::create(['nom' => 'Service B', 'sigle' => 'DOUBLE']);
        Service::create(['nom' => 'Service C', 'sigle' => 'DOUBLE']);
        $avant = [CategoriePersonnel::count(), Service::count(), Faculte::count(), StatutPersonnel::count()];

        $r = $this->importer([
            $this->ligne(['matricule' => 'E1', 'categorie' => 'Inconnue']),
            $this->ligne(['matricule' => 'E2', 'service' => 'Service inconnu']),
            $this->ligne(['matricule' => 'E3', 'service' => '', 'faculte' => 'Faculté inconnue']),
            $this->ligne(['matricule' => 'E4', 'statut' => 'Statut inconnu']),
            $this->ligne(['matricule' => 'E5', 'categorie' => 'Ancienne catégorie']),
            $this->ligne(['matricule' => 'E6', 'service' => 'DOUBLE']),
            $this->ligne(['matricule' => 'E7', 'categorie' => '']),
        ]);

        $this->assertSame(0, $r->crees);
        $this->assertSame([2, 3, 4, 5, 6, 7, 8], array_keys($r->erreurs));
        $this->assertStringContainsString('Catégorie « Inconnue » introuvable', $r->erreurs[2]);
        $this->assertStringContainsString('Service « Service inconnu » introuvable', $r->erreurs[3]);
        $this->assertStringContainsString('Faculté « Faculté inconnue » introuvable', $r->erreurs[4]);
        $this->assertStringContainsString('Statut « Statut inconnu » introuvable', $r->erreurs[5]);
        $this->assertStringContainsString('désactivé', $r->erreurs[6]);
        $this->assertStringContainsString('ambigu', $r->erreurs[7]);
        $this->assertStringContainsString('Catégorie manquante', $r->erreurs[8]);
        $this->assertSame($avant, [CategoriePersonnel::count(), Service::count(), Faculte::count(), StatutPersonnel::count()]);
        $this->assertSame(0, Personnel::count());
    }

    public function test_rattachement_manquant_refuse_mais_service_ou_faculte_ou_les_deux_acceptes(): void
    {
        $r = $this->importer([
            $this->ligne(['matricule' => 'R1', 'service' => '', 'faculte' => '']),
            $this->ligne(['matricule' => 'R2', 'nom' => 'Deux', 'service' => '', 'faculte' => 'FF']),
            $this->ligne(['matricule' => 'R3', 'nom' => 'Trois', 'service' => 'SFA', 'faculte' => 'FF']),
        ]);

        $this->assertSame([2], array_keys($r->erreurs));
        $this->assertSame(Personnel::MESSAGE_RATTACHEMENT, $r->erreurs[2]);
        $this->assertSame(2, $r->crees);
        $this->assertTrue(Personnel::aUnRattachement(1, null) && Personnel::aUnRattachement(null, 2) && ! Personnel::aUnRattachement(null, ''));
    }

    public function test_la_date_de_naissance_est_obligatoire_a_l_import(): void
    {
        $r = $this->importer([
            $this->ligne(['matricule' => 'D1', 'date_naissance' => '']),
            $this->ligne(['matricule' => 'D2', 'date_naissance' => null]),
            $this->ligne(['matricule' => 'D3', 'date_naissance' => 'inconnue']),
            $this->ligne(['matricule' => 'D4', 'date_naissance' => '1980-03-15']),
        ]);

        $this->assertSame([2, 3, 4], array_keys($r->erreurs));
        $this->assertSame('Date de naissance manquante.', $r->erreurs[2]);
        $this->assertSame('Date de naissance manquante.', $r->erreurs[3]);
        $this->assertStringContainsString('Date de naissance « inconnue » invalide', $r->erreurs[4]);
        $this->assertSame(1, $r->crees);
        $this->assertSame(['D4'], Personnel::pluck('matricule')->all());
    }

    public function test_une_colonne_date_de_naissance_absente_refuse_tout_le_fichier(): void
    {
        $sans = $this->ligne(['matricule' => 'D5']);
        unset($sans['date_naissance']);
        $r = $this->importer([$sans]);

        $this->assertSame([1], array_keys($r->erreurs));
        $this->assertStringContainsString('date_naissance', $r->erreurs[1]);
        $this->assertSame(0, Personnel::count());
    }

    public function test_le_modele_de_fichier_contient_une_date_de_naissance_valide_par_exemple(): void
    {
        $lignes = (new \App\Exports\ModeleImportPersonnel)->array();
        $col = array_search('date_naissance', $lignes[0], true);
        $this->assertNotFalse($col);
        foreach (array_slice($lignes, 1) as $exemple) {
            $this->assertNotEmpty($exemple[$col]);
            \App\Support\LectureCellules::date($exemple[$col]); // ne lève pas d'exception
        }
    }

    public function test_sexe_dates_email_et_nom_invalides_n_empechent_pas_les_autres_lignes(): void
    {
        $r = $this->importer([
            $this->ligne(['matricule' => 'V1', 'sexe' => 'X']),
            $this->ligne(['matricule' => 'V2', 'date_naissance' => '32/13/1980']),
            $this->ligne(['matricule' => 'V3', 'date_entree' => 'hier']),
            $this->ligne(['matricule' => 'V4', 'email' => 'pas-un-email']),
            $this->ligne(['matricule' => 'V5', 'nom' => '']),
            $this->ligne(['matricule' => 'V6', 'nom' => 'Valide', 'sexe' => 'Masculin']),
        ]);

        $this->assertSame([2, 3, 4, 5, 6], array_keys($r->erreurs));
        $this->assertStringContainsString('Sexe invalide', $r->erreurs[2]);
        $this->assertStringContainsString('Date de naissance « 32/13/1980 » invalide', $r->erreurs[3]);
        $this->assertStringContainsString("Date d'entrée « hier » invalide", $r->erreurs[4]);
        $this->assertStringContainsString('E-mail', $r->erreurs[5]);
        $this->assertStringContainsString('Nom manquant', $r->erreurs[6]);
        $this->assertSame(1, $r->crees);
        $this->assertSame('M', Personnel::firstOrFail()->sexe);
    }

    public function test_en_tetes_varies_et_colonne_obligatoire_absente(): void
    {
        $r = $this->importer([[
            'Matricule' => 'H1', ' NOM ' => 'Entetes', 'Post-nom' => 'Varies', 'Prénom' => 'Agent', 'Sexe' => 'm',
            'Date de naissance' => '1980-03-15', 'E-mail' => 'agent@exemple.invalid', 'Catégorie' => 'ENS',
            "Date d'entrée" => '01-10-2015', 'Service' => 'SFA', 'Téléphone' => '000',
        ]]);

        $this->assertSame(1, $r->crees, json_encode($r->erreurs));
        $p = Personnel::firstOrFail();
        $this->assertSame(['Varies', 'agent@exemple.invalid', '000', '1980-03-15'], [$p->postnom, $p->email, $p->telephone, $p->date_naissance->toDateString()]);

        $r = $this->importer([['matricule' => 'H2', 'nom' => 'Sans catégorie', 'sexe' => 'M', 'service' => 'SFA']]);
        $this->assertSame(0, $r->crees);
        $this->assertSame([1], array_keys($r->erreurs));
        $this->assertStringContainsString('categorie', $r->erreurs[1]);
    }

    public function test_les_valeurs_sont_du_texte_brut_jamais_des_formules(): void
    {
        $chemin = $this->fichierXlsx([array_keys($this->ligne()), array_values($this->ligne(['nom' => '=1+1', 'fonction' => '=HYPERLINK("http://exemple.invalid")']))]);

        $import = new ImportPersonnel;
        Excel::import($import, $chemin);

        $this->assertSame(1, $import->crees, json_encode($import->erreurs));
        $p = Personnel::firstOrFail();
        $this->assertSame('=1+1', $p->nom);
        $this->assertSame('=HYPERLINK("http://exemple.invalid")', $p->fonction);
    }

    public function test_lecture_d_un_vrai_fichier_xlsx_avec_dates_excel(): void
    {
        $entetes = array_keys($this->ligne());
        $dateExcel = 29295; // 1980-03-15
        $chemin = $this->fichierXlsx([
            $entetes,
            array_values($this->ligne(['date_naissance' => $dateExcel])),
            array_values($this->ligne(['matricule' => 'EX-0002', 'nom' => 'Deux'])),
        ]);

        $import = new ImportPersonnel;
        Excel::import($import, $chemin);

        $this->assertSame(2, $import->crees, json_encode($import->erreurs));
        $this->assertSame('1980-03-15', Personnel::where('matricule', 'EX-0001')->firstOrFail()->date_naissance->toDateString());
    }

    public function test_lecture_d_un_fichier_csv(): void
    {
        Storage::fake('local');
        $csv = implode("\n", [
            implode(',', array_keys($this->ligne())),
            implode(',', array_values($this->ligne())),
            implode(',', array_values($this->ligne(['matricule' => 'EX-0002', 'nom' => 'Deux']))),
        ]);
        Storage::disk('local')->put('liste.csv', $csv);

        $import = new ImportPersonnel;
        Excel::import($import, Storage::disk('local')->path('liste.csv'));

        $this->assertSame(2, $import->crees, json_encode($import->erreurs));
    }

    public function test_un_fichier_trop_long_est_refuse_en_entier(): void
    {
        $lignes = [$this->ligne(['matricule' => 'L1']), $this->ligne(['matricule' => 'L2', 'nom' => 'Deux']), $this->ligne(['matricule' => 'L3', 'nom' => 'Trois'])];

        $r = $this->importer($lignes, 2);
        $this->assertSame(0, $r->crees);
        $this->assertStringContainsString('Fichier trop long', $r->erreurs[1]);

        // Lecture réelle : le lecteur s'arrête à limite + 1 lignes, le fichier est quand même refusé.
        $chemin = $this->fichierXlsx(array_merge([array_keys($lignes[0])], array_map('array_values', $lignes)));
        $import = new ImportPersonnel(2);
        Excel::import($import, $chemin);
        $this->assertSame(0, $import->crees);
        $this->assertArrayHasKey(1, $import->erreurs);
        $this->assertSame(0, Personnel::count());

        $import = new ImportPersonnel(3);
        Excel::import($import, $chemin);
        $this->assertSame(3, $import->crees);
    }

    public function test_import_et_creation_journalises_comme_la_saisie_manuelle(): void
    {
        $admin = $this->utilisateur('super_admin');
        $this->actingAs($admin);

        $this->importer([$this->ligne()]);

        $p = Personnel::firstOrFail();
        $journal = Activity::where('subject_type', Personnel::class)->where('subject_id', $p->id)->where('event', 'created')->first();
        $this->assertNotNull($journal);
        $this->assertSame($admin->id, $journal->causer_id);
        $this->assertSame('EX-0001', $journal->properties['attributes']['matricule']);
    }

    public function test_une_ligne_qui_echoue_a_l_ecriture_ne_laisse_rien_en_base_et_n_arrete_pas_l_import(): void
    {
        Personnel::creating(function (Personnel $p) {
            if ($p->nom === 'Explose') {
                throw new \RuntimeException('panne simulée');
            }
        });

        $r = $this->importer([$this->ligne(['matricule' => 'T1', 'nom' => 'Explose']), $this->ligne(['matricule' => 'T2', 'nom' => 'Suite'])]);

        $this->assertSame(1, $r->crees);
        $this->assertStringContainsString('panne simulée', $r->erreurs[2]);
        $this->assertSame(['T2'], Personnel::pluck('matricule')->all());
    }

    public function test_l_action_importe_et_supprime_le_fichier(): void
    {
        Storage::fake('local');
        $this->actingAs($this->utilisateur('super_admin'));
        $csv = implode("\n", [
            implode(',', array_keys($this->ligne())),
            implode(',', array_values($this->ligne())),
            implode(',', array_values($this->ligne())), // doublon
        ]);

        Livewire::test(ListPersonnels::class)
            ->callAction('importer', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', $csv)])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(1, Personnel::count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports-temporaires'));
    }

    public function test_le_fichier_est_supprime_meme_si_illisible(): void
    {
        Storage::fake('local');
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(ListPersonnels::class)
            ->callAction('importer', ['fichier' => UploadedFile::fake()->createWithContent('liste.xlsx', 'ceci n\'est pas un classeur')])
            ->assertNotified('Fichier illisible');

        $this->assertSame(0, Personnel::count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports-temporaires'));
    }

    public function test_les_types_de_fichier_non_autorises_sont_refuses(): void
    {
        Storage::fake('local');
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(ListPersonnels::class)
            ->callAction('importer', ['fichier' => UploadedFile::fake()->create('script.php', 1, 'application/x-php')])
            ->assertHasActionErrors(['fichier']);

        $this->assertSame(0, Personnel::count());
    }

    public function test_le_modele_est_telechargeable_et_fictif(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));

        Livewire::test(ListPersonnels::class)->callAction('modele')->assertFileDownloaded('modele-import-personnel.xlsx');

        $this->assertSame(ModeleImportPersonnel::ENTETES, array_keys($this->ligne()));
        $this->assertCount(3, (new ModeleImportPersonnel)->array());
    }

    public function test_acces_par_role(): void
    {
        Storage::fake('local');

        $this->actingAs($this->utilisateur('super_admin'));
        Livewire::test(ListPersonnels::class)->assertActionVisible('importer')->assertActionVisible('modele');

        foreach (['comite', 'chef_de_service'] as $role) {
            $this->actingAs($this->utilisateur($role));
            Livewire::test(ListPersonnels::class)->assertActionHidden('importer')->assertActionHidden('modele');
        }

        foreach (['comite', 'chef_de_service'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $refuse = false;
            try {
                Livewire::test(ListPersonnels::class)
                    ->callAction('importer', ['fichier' => UploadedFile::fake()->createWithContent('liste.csv', implode("\n", [implode(',', array_keys($this->ligne())), implode(',', array_values($this->ligne()))]))]);
            } catch (\PHPUnit\Framework\AssertionFailedError) {
                $refuse = true; // l'action n'est pas appelable pour ce rôle
            }
            $this->assertTrue($refuse, "{$role} ne doit pas pouvoir lancer l'import");
            $this->assertSame(0, Personnel::count());
        }

        foreach (['scolarite', 'controle_recus', 'etudiant'] as $role) {
            $this->actingAs($this->utilisateur($role));
            Livewire::test(ListPersonnels::class)->assertForbidden();
        }
    }
}
