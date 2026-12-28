<?php

namespace Tests\Feature;

use App\Filament\Resources\Paiements\Pages\CreatePaiement;
use App\Models\Paiement;
use App\Models\Recu;
use App\Services\PreuvePaiement;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Preuve (photo ou scan) jointe à un paiement saisi à la main. Données fictives uniquement. */
class M3PreuvePaiementTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        Storage::fake('local');
    }

    private function saisir(array $extra = [], string $role = 'controle_recus')
    {
        $this->actingAs($this->utilisateur($role));

        return Livewire::test(CreatePaiement::class)->fillForm($extra + [
            'etudiant_id' => $this->etudiant->id, 'montant' => 250, 'devise' => 'USD', 'date_paiement' => '2026-11-05',
        ])->call('create');
    }

    private function pdf(string $corps = 'a'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('preuve.pdf', "%PDF-1.4\n% $corps\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    public function test_saisie_sans_preuve_reste_possible(): void
    {
        $this->saisir()->assertHasNoFormErrors();

        $this->assertSame(1, Paiement::count());
        $this->assertSame(0, Recu::count());
    }

    public function test_une_photo_cree_un_recu_valide_lie_au_paiement_reduit_prive_et_journalise(): void
    {
        $this->saisir(['preuve' => UploadedFile::fake()->image('photo.png', 3200, 2400)])->assertHasNoFormErrors();

        $paiement = Paiement::firstOrFail();
        $recu = Recu::firstOrFail();
        $this->assertSame($paiement->id, $recu->paiement_id);
        $this->assertSame($this->etudiant->id, $recu->etudiant_id);
        $this->assertSame('valide', $recu->statut);
        $this->assertSame(auth()->id(), $recu->valide_par);
        $this->assertNotNull($recu->valide_le);
        $this->assertSame(64, strlen($recu->empreinte));
        $this->assertSame('rapproche', $paiement->statut_rapprochement);

        // Fichier privé, nom aléatoire, jamais dans public/, image réduite à 1 600 px.
        $this->assertMatchesRegularExpression('#^recus/'.$this->etudiant->id.'/[A-Za-z0-9]{40}\.jpg$#', $recu->fichier);
        Storage::disk('local')->assertExists($recu->fichier);
        Storage::disk('public')->assertMissing($recu->fichier);
        [$l, $h] = getimagesizefromstring(Storage::disk('local')->get($recu->fichier));
        $this->assertSame(1600, max($l, $h));

        $this->assertTrue(Activity::where('log_name', 'finances')->where('description', 'Preuve de paiement jointe')->where('subject_id', $recu->id)->where('causer_id', auth()->id())->exists());
    }

    public function test_un_pdf_est_conserve_tel_quel(): void
    {
        $fichier = $this->pdf('un');
        $this->saisir(['preuve' => $fichier])->assertHasNoFormErrors();

        $recu = Recu::firstOrFail();
        $this->assertStringEndsWith('.pdf', $recu->fichier);
        $this->assertSame(file_get_contents($fichier->getRealPath()), Storage::disk('local')->get($recu->fichier));
    }

    public function test_les_types_interdits_sont_refuses_et_aucun_paiement_n_est_cree(): void
    {
        $service = app(PreuvePaiement::class);
        $p = Paiement::create(['etudiant_id' => $this->etudiant->id, 'montant' => 10, 'devise' => 'USD', 'date_paiement' => '2026-11-05']);
        $user = $this->utilisateur('controle_recus');

        foreach ([
            UploadedFile::fake()->createWithContent('faux.pdf', '<?php echo 1; ?>'),          // nom PDF, contenu PHP
            UploadedFile::fake()->createWithContent('page.jpg', '<html><script>1</script></html>'),
            UploadedFile::fake()->createWithContent('vide.pdf', ''),
        ] as $fichier) {
            try {
                $service->joindre($p, $fichier, $user);
                $this->fail('Le fichier aurait dû être refusé.');
            } catch (DomainException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $this->assertSame(0, Recu::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // À l'écran : type refusé par le formulaire, rien n'est créé.
        $this->saisir(['preuve' => UploadedFile::fake()->createWithContent('x.txt', 'texte')])->assertHasFormErrors(['preuve']);
        $this->assertSame(1, Paiement::count()); // seulement celui créé plus haut
    }

    public function test_un_fichier_de_plus_de_5_mo_est_refuse(): void
    {
        $this->saisir(['preuve' => UploadedFile::fake()->create('gros.pdf', 5121, 'application/pdf')])->assertHasFormErrors(['preuve']);

        $this->assertSame(0, Paiement::count());
    }

    public function test_un_doublon_de_fichier_est_refuse_sans_creer_le_paiement(): void
    {
        $this->saisir(['preuve' => $this->pdf('meme')])->assertHasNoFormErrors();
        $this->assertSame(1, Paiement::count());

        $this->saisir(['preuve' => $this->pdf('meme'), 'montant' => 99]);

        $this->assertSame(1, Paiement::count());
        $this->assertSame(1, Recu::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_un_fichier_deja_depose_par_un_etudiant_compte_comme_doublon(): void
    {
        $fichier = $this->pdf('etudiant');
        Recu::create(['etudiant_id' => $this->etudiant->id, 'reference' => 'R-ETU', 'fichier' => 'recus/x.pdf', 'empreinte' => hash('sha256', file_get_contents($fichier->getRealPath()))]);

        $this->saisir(['preuve' => $fichier]);

        $this->assertSame(0, Paiement::count());
    }

    public function test_acces_reserve_au_controle_des_recus_et_au_super_admin(): void
    {
        $p = Paiement::create(['etudiant_id' => $this->etudiant->id, 'montant' => 10, 'devise' => 'USD', 'date_paiement' => '2026-11-05']);

        foreach (['scolarite', 'comite', 'chef_de_service', 'etudiant', 'personnel'] as $role) {
            try {
                app(PreuvePaiement::class)->joindre($p, $this->pdf($role), $this->utilisateur($role));
                $this->fail("Le rôle $role ne doit pas pouvoir joindre une preuve.");
            } catch (DomainException $e) {
                $this->assertStringContainsString('service de contrôle', $e->getMessage());
            }
            $this->actingAs($this->utilisateur($role))->get('/admin/paiements/create')->assertForbidden();
        }
        $this->assertSame(0, Recu::count());

        foreach (['controle_recus', 'super_admin'] as $i => $role) {
            $this->saisir(['preuve' => $this->pdf("ok$i"), 'montant' => 10 + $i], $role)->assertHasNoFormErrors();
        }
        $this->assertSame(2, Recu::count());
    }

    /** Remplace l'ancien test qui exigeait `capture` : un `capture` peut empêcher de choisir un PDF, le champ accepte donc photo ET PDF sans lui. */
    public function test_le_champ_accepte_photo_et_pdf_sans_forcer_l_appareil_photo(): void
    {
        $this->actingAs($this->utilisateur('controle_recus'));

        Livewire::test(CreatePaiement::class)->assertFormFieldExists('preuve', fn ($champ) => $champ->getAcceptedFileTypes() === ['image/jpeg', 'image/png', 'image/webp', 'application/pdf']
            && ! array_key_exists('capture', $champ->getExtraInputAttributes()));

        $this->assertStringNotContainsString('capture=', $this->get('/admin/paiements/create')->assertOk()->getContent());
    }
}
