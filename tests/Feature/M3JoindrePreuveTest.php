<?php

namespace Tests\Feature;

use App\Filament\Resources\Paiements\Pages\ListPaiements;
use App\Models\ImportBanque;
use App\Models\Paiement;
use App\Models\Recu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Action « Joindre une preuve » sur un paiement existant (saisi ou importé). Données et fichiers fictifs. */
class M3JoindrePreuveTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        Storage::fake('local');
    }

    private function pdf(string $corps = 'a'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('preuve.pdf', "%PDF-1.4\n% $corps\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function paiement(array $extra = []): Paiement
    {
        return Paiement::create($extra + ['etudiant_id' => $this->etudiant->id, 'montant' => 100, 'devise' => 'USD', 'date_paiement' => '2026-11-05', 'source' => 'saisie']);
    }

    private function joindre(Paiement $p, $fichier, string $role = 'controle_recus')
    {
        $this->actingAs($this->utilisateur($role));

        return Livewire::test(ListPaiements::class)->callTableAction('joindre_preuve', $p, ['preuve' => $fichier]);
    }

    public function test_paiement_saisi_sans_preuve_recoit_un_recu_valide_journalise(): void
    {
        $p = $this->paiement();

        $this->joindre($p, UploadedFile::fake()->image('photo.png', 3200, 2400))->assertHasNoTableActionErrors();

        $recu = Recu::firstOrFail();
        $this->assertSame([$p->id, $this->etudiant->id, 'valide', auth()->id()], [$recu->paiement_id, $recu->etudiant_id, $recu->statut, $recu->valide_par]);
        [$l, $h] = getimagesizefromstring(Storage::disk('local')->get($recu->fichier)); // mêmes traitements que PreuvePaiement
        $this->assertSame(1600, max($l, $h));
        $this->assertTrue(Activity::where('description', 'Preuve de paiement jointe')->where('subject_id', $recu->id)->where('causer_id', auth()->id())->exists());
    }

    public function test_paiement_importe_de_la_banque_peut_recevoir_une_preuve_pdf(): void
    {
        $import = ImportBanque::create(['fichier' => 'fictif.csv']);
        $p = $this->paiement(['source' => 'import_banque', 'imports_banque_id' => $import->id, 'reference_banque' => 'BQ-1']);

        $this->joindre($p, $this->pdf('import'))->assertHasNoTableActionErrors();

        $recu = Recu::firstOrFail();
        $this->assertSame($p->id, $recu->paiement_id);
        $this->assertSame('BQ-1', $recu->reference);
        $this->assertStringEndsWith('.pdf', $recu->fichier);
    }

    public function test_paiement_dont_le_recu_est_rejete_peut_recevoir_une_preuve(): void
    {
        $p = $this->paiement();
        Recu::create(['paiement_id' => $p->id, 'etudiant_id' => $this->etudiant->id, 'reference' => 'R-REJ', 'fichier' => 'recus/x.pdf', 'empreinte' => str_repeat('a', 64), 'statut' => 'rejete', 'motif_rejet' => 'Illisible']);

        $this->joindre($p, $this->pdf('apres-rejet'))->assertHasNoTableActionErrors();

        $this->assertSame(1, Recu::where('statut', 'valide')->where('paiement_id', $p->id)->count());
    }

    public function test_l_action_est_masquee_si_une_preuve_existe_deja_ou_si_le_paiement_est_annule(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));
        $avecPreuve = $this->paiement(['reference_banque' => 'A']);
        Recu::create(['paiement_id' => $avecPreuve->id, 'etudiant_id' => $this->etudiant->id, 'reference' => 'R-1', 'fichier' => 'recus/y.pdf', 'empreinte' => str_repeat('b', 64), 'statut' => 'valide']);
        $annule = $this->paiement(['reference_banque' => 'B', 'annule_le' => now(), 'motif_annulation' => 'Erreur']);
        $libre = $this->paiement(['reference_banque' => 'C']);

        Livewire::test(ListPaiements::class)
            ->assertTableActionHidden('joindre_preuve', $avecPreuve)
            ->assertTableActionHidden('joindre_preuve', $annule)
            ->assertTableActionVisible('joindre_preuve', $libre);
    }

    public function test_paiement_sans_etudiant_message_clair_et_aucun_recu(): void
    {
        $p = $this->paiement(['etudiant_id' => null, 'statut_rapprochement' => 'ecart', 'type_ecart' => 'sans_etudiant']);

        $this->joindre($p, $this->pdf('orphelin'))->assertNotified("Ce paiement n'a pas d'étudiant identifié : rapprochez-le d'abord (écran Écarts), puis joignez la preuve.");

        $this->assertSame(0, Recu::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_doublon_de_fichier_refuse_sans_rien_creer(): void
    {
        $this->joindre($this->paiement(['reference_banque' => 'P1']), $this->pdf('meme'));
        $this->assertSame(1, Recu::count());

        $this->joindre($this->paiement(['reference_banque' => 'P2']), $this->pdf('meme'))->assertNotified();

        $this->assertSame(1, Recu::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_un_contenu_interdit_est_refuse(): void
    {
        $this->joindre($this->paiement(), UploadedFile::fake()->createWithContent('faux.pdf', '<?php echo 1;'))->assertNotified();

        $this->assertSame(0, Recu::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_roles_autorises(): void
    {
        foreach (['controle_recus', 'super_admin', 'service_numerique'] as $i => $role) {
            $p = $this->paiement(['reference_banque' => "OK-$i"]);
            $this->joindre($p, $this->pdf("role$i"), $role)->assertHasNoTableActionErrors();
            $this->assertSame(1, Recu::where('paiement_id', $p->id)->where('statut', 'valide')->count(), "Rôle $role");
        }
    }

    public function test_roles_refuses_ne_voient_pas_l_ecran_et_le_service_refuse(): void
    {
        $p = $this->paiement();

        foreach (['scolarite', 'comite', 'chef_de_service', 'etudiant', 'personnel'] as $role) {
            $u = $this->utilisateur($role);
            $this->actingAs($u)->get('/admin/paiements')->assertForbidden();
            $this->assertThrows(fn () => app(\App\Services\PreuvePaiement::class)->joindre($p, $this->pdf($role), $u), \DomainException::class);
        }
        $this->assertSame(0, Recu::count());
    }
}
