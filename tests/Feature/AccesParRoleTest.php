<?php

namespace Tests\Feature;

use App\Filament\Pages\TableauDeBordPage;
use App\Filament\Resources\Personnels\Pages\ListPersonnels;
use App\Filament\Widgets\ChiffresClesWidget;
use App\Models\Recu;
use App\Models\User;
use App\Services\CompteEtudiant;
use App\Services\ValidationRecus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/**
 * Matrice d'accès par rôle. Décision de Chadrack : le Service Numérique a les mêmes droits que le super
 * administrateur ; tous les autres rôles gardent exactement leurs droits d'avant. Chaque ligne = un écran ou une
 * action, la liste = les seuls rôles autorisés (tous les autres sont refusés).
 */
class AccesParRoleTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    private const ROLES = ['super_admin', 'service_numerique', 'comite', 'scolarite', 'controle_recus', 'chef_de_service', 'etudiant', 'personnel'];

    private const ADMINS = ['super_admin', 'service_numerique'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
    }

    /** @return array<string, array{0: string, 1: array<int, string>}> */
    public static function ecrans(): array
    {
        $admins = self::ADMINS;

        return [
            'accueil du panneau' => ['/admin', ['super_admin', 'service_numerique', 'comite', 'scolarite', 'controle_recus', 'chef_de_service']],
            'facultés (paramétrage)' => ['/admin/facultes', $admins],
            'frais (paramétrage)' => ['/admin/frais', $admins],
            'taux de change' => ['/admin/taux-changes', $admins],
            'réglages' => ['/admin/parametres', $admins],
            'comptes et rôles' => ['/admin/users', $admins],
            'création d\'un compte' => ['/admin/users/create', $admins],
            'catégories du personnel' => ['/admin/categories-personnel', $admins],
            'étudiants' => ['/admin/etudiants', ['super_admin', 'service_numerique', 'scolarite']],
            'nouvel étudiant' => ['/admin/etudiants/create', ['super_admin', 'service_numerique', 'scolarite']],
            'personnel (lecture)' => ['/admin/personnels', ['super_admin', 'service_numerique', 'comite', 'chef_de_service']],
            'personnel (création)' => ['/admin/personnels/create', $admins],
            'paiements' => ['/admin/paiements', ['super_admin', 'service_numerique', 'controle_recus']],
            'reçus déposés' => ['/admin/recus', ['super_admin', 'service_numerique', 'controle_recus']],
            'écarts' => ['/admin/ecarts', ['super_admin', 'service_numerique', 'controle_recus']],
            'import bancaire' => ['/admin/imports-banque', ['super_admin', 'service_numerique', 'controle_recus']],
        ];
    }

    public function test_matrice_des_ecrans_par_role(): void
    {
        foreach (self::ecrans() as $nom => [$url, $autorises]) {
            foreach (self::ROLES as $role) {
                $reponse = $this->actingAs($this->utilisateur($role))->get($url);
                in_array($role, $autorises, true)
                    ? $reponse->assertOk("« $nom » doit s'ouvrir pour $role")
                    : $reponse->assertForbidden("« $nom » doit être refusé à $role");
            }
            auth()->logout();
            $this->get($url)->assertRedirect(); // visiteur : renvoyé à la connexion
        }
    }

    public function test_tableau_de_bord_et_exports_par_role(): void
    {
        $autorises = ['super_admin', 'service_numerique', 'comite'];
        foreach (['super_admin', 'service_numerique', 'comite', 'scolarite', 'controle_recus', 'chef_de_service'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $attendu = in_array($role, $autorises, true);
            $this->assertSame($attendu, auth()->user()->peutVoirLeTableauDeBord(), $role);
            $this->assertSame($attendu, ChiffresClesWidget::canView(), $role);
            $test = Livewire::test(TableauDeBordPage::class);
            $attendu
                ? $test->assertActionVisible('exporter_excel')->assertActionVisible('exporter_pdf')
                : $test->assertActionDoesNotExist('exporter_excel')->assertActionDoesNotExist('exporter_pdf');
        }
        foreach (['etudiant', 'personnel'] as $role) {
            $this->assertFalse($this->utilisateur($role)->peutVoirLeTableauDeBord());
        }
    }

    public function test_import_et_modele_du_personnel_par_role(): void
    {
        foreach (self::ROLES as $role) {
            if (in_array($role, ['etudiant', 'personnel'], true)) {
                continue; // pas d'accès au panneau
            }
            $this->actingAs($this->utilisateur($role));
            if (! in_array($role, ['super_admin', 'service_numerique', 'comite', 'chef_de_service'], true)) {
                continue; // écran fermé : voir test_matrice_des_ecrans_par_role
            }
            $test = Livewire::test(ListPersonnels::class);
            in_array($role, self::ADMINS, true)
                ? $test->assertActionVisible('importer')->assertActionVisible('modele')
                : $test->assertActionHidden('importer')->assertActionHidden('modele');
        }
    }

    public function test_fichiers_de_recus_et_validation_par_role(): void
    {
        $recu = Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'REF-X', 'fichier' => 'recus/x/f.pdf', 'statut' => 'en_attente']);
        Storage::disk(Recu::DISQUE)->put($recu->fichier, '%PDF-1.4 fictif');
        $autorises = ['super_admin', 'service_numerique', 'controle_recus'];

        foreach (self::ROLES as $role) {
            $user = $this->utilisateur($role);
            $this->assertSame(in_array($role, $autorises, true), $recu->peutEtreVuPar($user), "voir le fichier : $role");

            $reponse = $this->actingAs($user)->get(route('recus.fichier', $recu->id));
            in_array($role, $autorises, true) ? $reponse->assertOk() : $reponse->assertStatus($role === 'etudiant' ? 404 : 403);

            try {
                app(ValidationRecus::class)->rejeter($recu->fresh(), $user, 'Motif fictif');
                $this->assertContains($role, $autorises, "valider/rejeter un reçu ne doit pas être permis à $role");
                Recu::whereKey($recu->id)->update(['statut' => 'en_attente', 'motif_rejet' => null]);
            } catch (\DomainException) {
                $this->assertNotContains($role, $autorises, "valider/rejeter un reçu doit être permis à $role");
            }
        }
    }

    public function test_creation_et_reinitialisation_de_compte_etudiant_par_role(): void
    {
        $autorises = ['super_admin', 'service_numerique', 'scolarite'];
        foreach (self::ROLES as $role) {
            $this->assertSame(in_array($role, $autorises, true), CompteEtudiant::peutGerer($this->utilisateur($role)), $role);
        }
        $inactif = $this->utilisateur('service_numerique');
        $inactif->update(['actif' => false]);
        $this->assertFalse(CompteEtudiant::peutGerer($inactif));
        $this->assertFalse(CompteEtudiant::peutGerer(null));
    }

    public function test_un_service_numerique_desactive_n_entre_pas(): void
    {
        $u = $this->utilisateur('service_numerique');
        $u->update(['actif' => false]);
        $this->actingAs($u)->get('/admin')->assertForbidden();
        $this->assertFalse($u->peutVoirLeTableauDeBord());
    }

    public function test_une_seule_definition_de_l_administrateur(): void
    {
        foreach (self::ROLES as $role) {
            $this->assertSame(in_array($role, self::ADMINS, true), $this->utilisateur($role)->estAdministrateur(), $role);
        }
        $this->assertSame(self::ADMINS, User::ROLES_ADMINISTRATEUR);
        $this->assertContains('service_numerique', User::ROLES_PANNEAU);
        $this->assertNotContains('etudiant', User::ROLES_PANNEAU);
        $this->assertNotContains('personnel', User::ROLES_PANNEAU);
    }

    public function test_aucun_controle_disperse_du_role_super_admin_dans_le_code(): void
    {
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($fichiers as $f) {
            if ($f->getExtension() !== 'php' || str_ends_with($f->getPathname(), 'Models/User.php')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression("/hasA?n?y?Role\\([^)]*super_admin/", file_get_contents($f->getPathname()), $f->getPathname());
        }
    }
}
