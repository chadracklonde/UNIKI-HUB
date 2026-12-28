<?php

namespace Tests\Feature;

use App\Models\Recu;
use App\Services\DepotRecu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/** F4.3 : dépôt d'un reçu par l'étudiant. Fichiers fictifs, disque de test (jamais de vrai reçu). */
class M4DepotRecuTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        Storage::fake(Recu::DISQUE);
        $this->avecCompte($this->etudiant);
        $this->actingAs($this->etudiant->user);
    }

    private function champs(array $surcharge = []): array
    {
        return $surcharge + [
            'reference' => 'REF-2027-001', 'montant' => '400,00', 'devise' => 'USD', 'date_recu' => '2026-11-01',
            'frais' => '', 'fichier' => UploadedFile::fake()->image('photo.jpg', 800, 600),
        ];
    }

    /** Remplace l'ancien test d'un champ unique avec `capture` : deux moyens d'envoi, dont un sans `capture` pour pouvoir choisir un PDF. */
    public function test_deux_champs_photo_avec_appareil_et_fichier_sans_capture_sans_javascript_et_accessibles(): void
    {
        $reponse = $this->get(route('etudiant.deposer'))->assertOk();
        $html = $reponse->getContent();

        preg_match('#<input[^>]*\bid="photo"[^>]*>#', $html, $photo);
        preg_match('#<input[^>]*\bid="fichier"[^>]*>#', $html, $fichier);
        $this->assertNotEmpty($photo, 'champ photo introuvable');
        $this->assertNotEmpty($fichier, 'champ fichier introuvable');

        // « Prendre une photo » : images seulement, appareil arrière.
        $this->assertStringContainsString('type="file"', $photo[0]);
        $this->assertStringContainsString('accept="image/*"', $photo[0]);
        $this->assertStringContainsString('capture="environment"', $photo[0]);
        // « Choisir un fichier » : photo ou PDF, SANS capture (sinon certains téléphones ne proposent plus les fichiers).
        $this->assertStringContainsString('type="file"', $fichier[0]);
        $this->assertStringContainsString('accept="image/*,application/pdf"', $fichier[0]);
        $this->assertStringNotContainsString('capture', $fichier[0]);
        // Aucun des deux n'est obligatoire à lui seul : l'un OU l'autre (contrôlé côté serveur).
        $this->assertStringNotContainsString('required', $photo[0]);
        $this->assertStringNotContainsString('required', $fichier[0]);

        // Accessibilité : un label relié par champ, une aide reliée par aria-describedby, groupe nommé par une légende.
        $this->assertStringContainsString('<label for="photo">Prendre une photo</label>', $html);
        $this->assertStringContainsString('<label for="fichier">Choisir un fichier (photo ou PDF)</label>', $html);
        $this->assertStringContainsString('aria-describedby="aide-photo"', $photo[0]);
        $this->assertStringContainsString('aria-describedby="aide-fichier"', $fichier[0]);
        $this->assertStringContainsString('id="aide-photo"', $html);
        $this->assertStringContainsString('id="aide-fichier"', $html);
        $this->assertMatchesRegularExpression('#<fieldset[^>]*>\s*<legend>#', $html);

        // Toujours aucun script : la page n'en contient pas et la politique de sécurité n'en autorise aucun.
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString("script-src 'none'", $reponse->headers->get('Content-Security-Policy'));
    }

    public function test_une_photo_envoyee_par_le_champ_appareil_photo_est_deposee(): void
    {
        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['fichier' => null, 'photo' => UploadedFile::fake()->image('photo.jpg', 2400, 1800)]))
            ->assertRedirect(route('etudiant.paiements'));

        $recu = Recu::firstOrFail();
        $this->assertSame($this->etudiant->id, $recu->etudiant_id);
        $this->assertStringEndsWith('.jpg', $recu->fichier);
        Storage::disk(Recu::DISQUE)->assertExists($recu->fichier);
        [$l, $h] = getimagesizefromstring(Storage::disk(Recu::DISQUE)->get($recu->fichier));
        $this->assertSame(1600, max($l, $h)); // mêmes traitements que l'autre champ
    }

    public function test_un_pdf_envoye_par_le_champ_fichier_est_depose_tel_quel(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['fichier' => $pdf]))->assertRedirect(route('etudiant.paiements'));

        $recu = Recu::firstOrFail();
        $this->assertStringEndsWith('.pdf', $recu->fichier);
        $this->assertSame(file_get_contents($pdf->getRealPath()), Storage::disk(Recu::DISQUE)->get($recu->fichier));
    }

    public function test_un_contenu_qui_n_est_ni_une_image_ni_un_pdf_est_refuse_par_l_un_comme_par_l_autre_champ(): void
    {
        foreach (['photo', 'fichier'] as $champ) {
            $faux = UploadedFile::fake()->createWithContent('faux.jpg', '<html><script>1</script></html>');
            $this->post(route('etudiant.deposer.envoyer'), $this->champs(['fichier' => null, $champ => $faux]))->assertSessionHasErrors($champ);
        }
        $this->assertSame(0, Recu::count());
    }

    public function test_aucune_piece_ou_deux_pieces_sont_refusees(): void
    {
        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['fichier' => null]))->assertSessionHasErrors(['fichier' => 'Joignez la photo ou le PDF de votre reçu.']);
        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['photo' => UploadedFile::fake()->image('a.jpg')]))->assertSessionHasErrors('fichier');

        $this->assertSame(0, Recu::count());
        $this->assertSame([], Storage::disk(Recu::DISQUE)->allFiles());
    }

    public function test_un_doublon_de_fichier_est_refuse_quel_que_soit_le_champ(): void
    {
        $contenu = "%PDF-1.4\n% meme\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['fichier' => UploadedFile::fake()->createWithContent('a.pdf', $contenu)]))->assertRedirect(route('etudiant.paiements'));

        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['reference' => 'AUTRE-REF', 'fichier' => null, 'photo' => UploadedFile::fake()->createWithContent('b.pdf', $contenu)]))
            ->assertSessionHasErrors('photo'); // le message est rattaché au champ utilisé
        $this->assertSame(1, Recu::count());
    }

    public function test_les_limites_de_5_mo_et_1600_px_sont_inchangees(): void
    {
        $this->assertSame(5120, DepotRecu::TAILLE_MAX_KO);
        $this->post(route('etudiant.deposer.envoyer'), $this->champs(['fichier' => UploadedFile::fake()->create('gros.pdf', 5121, 'application/pdf')]))->assertSessionHasErrors('fichier');
        $this->assertStringContainsString('5 Mo', $this->get(route('etudiant.deposer'))->getContent());
    }

    private function deposer(array $surcharge = [])
    {
        return $this->post(route('etudiant.deposer.envoyer'), $this->champs($surcharge));
    }

    /** Vrai fichier téléversé (non « fake ») : son type est lu dans le contenu, comme avec un vrai navigateur. */
    private function reel(string $nomClient, string $contenu): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'recu');
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nomClient, null, null, true);
    }

    private function pdf(string $nom = 'recu.pdf', string $corps = 'fictif'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n% $corps\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    public function test_le_formulaire_s_affiche_avec_les_frais_de_l_etudiant(): void
    {
        $this->connexe('Carte étudiant', 25);
        $this->get(route('etudiant.deposer'))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="_token"', false)
            ->assertSee('Frais académiques – tranche 1')->assertSee('Carte étudiant')
            ->assertDontSee('name="etudiant_id"', false)->assertDontSee('name="etudiant"', false);
    }

    public function test_depot_d_une_photo_valide(): void
    {
        $this->deposer(['reference' => 'REF-A', 'montant' => '1 250,50'])->assertRedirect(route('etudiant.paiements'))->assertSessionHas('info');

        $recu = Recu::firstOrFail();
        $this->assertSame($this->etudiant->id, $recu->etudiant_id);
        $this->assertSame('en_attente', $recu->statut);
        $this->assertSame('REF-A', $recu->reference);
        $this->assertSame('1250.50', $recu->montant_declare);
        $this->assertSame('USD', $recu->devise_declaree);
        $this->assertSame('2026-11-01', $recu->date_recu->toDateString());
        $this->assertNull($recu->paiement_id); // le rapprochement reste au service de contrôle
        $this->assertMatchesRegularExpression('#^recus/'.$this->etudiant->id.'/[A-Za-z0-9]{40}\.jpg$#', $recu->fichier);
        Storage::disk(Recu::DISQUE)->assertExists($recu->fichier);
        $this->assertSame(64, strlen($recu->empreinte));
        $this->assertTrue(Activity::where('description', 'Dépôt de reçu')->where('causer_id', $this->etudiant->user_id)->exists());
        $this->get(route('etudiant.paiements'))->assertSee('REF-A')->assertSee('En attente');
    }

    public function test_depot_d_un_pdf_valide_conserve_tel_quel(): void
    {
        $fichier = $this->pdf();
        $this->deposer(['fichier' => $fichier])->assertRedirect(route('etudiant.paiements'));

        $recu = Recu::firstOrFail();
        $this->assertStringEndsWith('.pdf', $recu->fichier);
        $this->assertSame(file_get_contents($fichier->getRealPath()), Storage::disk(Recu::DISQUE)->get($recu->fichier));
    }

    public function test_la_photo_est_reduite_et_ses_metadonnees_retirees(): void
    {
        $this->deposer(['fichier' => UploadedFile::fake()->image('grande.png', 3200, 2400)])->assertRedirect();

        $recu = Recu::firstOrFail();
        $this->assertStringEndsWith('.jpg', $recu->fichier);
        [$l, $h, $type] = getimagesizefromstring(Storage::disk(Recu::DISQUE)->get($recu->fichier));
        $this->assertSame(1600, $l);
        $this->assertSame(1200, $h);
        $this->assertSame(IMAGETYPE_JPEG, $type);
    }

    public function test_un_type_interdit_est_refuse_meme_avec_une_extension_trompeuse(): void
    {
        // 1. Contrôle du formulaire, sur le contenu réel (fichiers téléversés réels).
        foreach (['php.jpg' => '<?php echo "pirate"; ?>', 'page.png' => '<html><script>alert(1)</script></html>', 'texte.pdf' => 'juste du texte', 'archive.webp' => "PK\x03\x04fictif"] as $nom => $contenu) {
            $this->deposer(['fichier' => $this->reel($nom, $contenu)])->assertSessionHasErrors('fichier');
        }
        // 2. Défense en profondeur : le service relit le type dans le contenu même si le formulaire était contourné.
        $faux = [
            'php.jpg' => '<?php echo "pirate"; ?>',
            'page.pdf' => '<html><script>alert(1)</script></html>',
            'script.png' => "#!/bin/sh\necho pirate",
            'texte.webp' => 'juste du texte',
            'archive.pdf' => "PK\x03\x04fictif",
            'vide.jpg' => '',
        ];
        foreach ($faux as $nom => $contenu) {
            $this->deposer(['fichier' => UploadedFile::fake()->createWithContent($nom, $contenu)])->assertSessionHasErrors('fichier');
        }
        // Un nom qui finit par .php est refusé d'emblée (règle de Laravel), même si le contenu est un PDF.
        $modele = $this->pdf();
        $contenuPdf = file_get_contents($modele->getRealPath());
        $this->deposer(['reference' => 'REF-PHP', 'fichier' => $this->reel('malin.php', $contenuPdf)])->assertSessionHasErrors('fichier');
        // Contenu réel de PDF sous un nom d'image : accepté, mais stocké sous l'extension du type réel (jamais celle du client).
        $this->deposer(['reference' => 'REF-PDF-JPG', 'fichier' => $this->reel('photo.jpg', $contenuPdf)])->assertSessionDoesntHaveErrors();
        $this->assertStringEndsWith('.pdf', Recu::firstOrFail()->fichier);
        $this->assertSame(1, Recu::count());
        $this->assertSame([], array_filter(Storage::disk(Recu::DISQUE)->allFiles(), fn ($f) => preg_match('/\.(php|phtml|html|sh)$/i', $f)));
    }

    public function test_le_service_refuse_un_faux_fichier_meme_si_le_formulaire_etait_contourne(): void
    {
        $this->expectException(\DomainException::class);
        app(DepotRecu::class)->deposer($this->etudiant, $this->etudiant->user, ['reference' => 'R', 'montant' => '1', 'devise' => 'USD', 'date_recu' => '2026-11-01'], $this->reel('photo.jpg', '<?php system($_GET["c"]);'));
    }

    public function test_un_fichier_trop_lourd_est_refuse(): void
    {
        $this->deposer(['fichier' => UploadedFile::fake()->create('gros.pdf', DepotRecu::TAILLE_MAX_KO + 1, 'application/pdf')])
            ->assertSessionHasErrors('fichier');
        $this->assertSame(0, Recu::count());
        $this->assertSame([], Storage::disk(Recu::DISQUE)->allFiles());
    }

    public function test_champs_obligatoires_et_valeurs_invalides(): void
    {
        $this->deposer(['reference' => '', 'montant' => '', 'date_recu' => '', 'devise' => ''])->assertSessionHasErrors(['reference', 'montant', 'date_recu', 'devise']);
        $this->deposer(['montant' => '-5'])->assertSessionHasErrors('montant');
        $this->deposer(['montant' => '0'])->assertSessionHasErrors('montant');
        $this->deposer(['montant' => '12,345'])->assertSessionHasErrors('montant');
        $this->deposer(['montant' => 'abc'])->assertSessionHasErrors('montant');
        $this->deposer(['date_recu' => now()->addDay()->toDateString()])->assertSessionHasErrors('date_recu');
        $this->deposer(['devise' => 'EUR'])->assertSessionHasErrors('devise');
        $this->deposer(['fichier' => null])->assertSessionHasErrors('fichier');
        $this->assertSame(0, Recu::count());
    }

    public function test_l_etudiant_est_toujours_celui_de_la_session_meme_si_le_formulaire_en_envoie_un_autre(): void
    {
        $x = $this->autreEtudiant();

        $this->deposer(['etudiant_id' => $x['autre']->id, 'etudiant' => $x['autre']->id, 'user_id' => $x['compte']->id, 'statut' => 'valide', 'paiement_id' => $x['paiement']->id, 'valide_par' => $x['compte']->id])
            ->assertRedirect(route('etudiant.paiements'));

        $recu = Recu::where('reference', 'REF-2027-001')->firstOrFail();
        $this->assertSame($this->etudiant->id, $recu->etudiant_id);
        $this->assertSame('en_attente', $recu->statut);   // un statut envoyé par le formulaire est ignoré
        $this->assertNull($recu->paiement_id);
        $this->assertNull($recu->valide_par);
        $this->assertSame(0, Recu::where('etudiant_id', $x['autre']->id)->where('reference', 'REF-2027-001')->count());
    }

    public function test_le_fichier_est_sur_le_disque_prive_jamais_dans_public(): void
    {
        $this->deposer()->assertRedirect();
        $recu = Recu::firstOrFail();

        $this->assertSame('local', Recu::DISQUE);
        Storage::disk('public')->assertMissing($recu->fichier);
        $this->assertFileDoesNotExist(public_path($recu->fichier));
        $this->assertFileDoesNotExist(public_path('storage/'.$recu->fichier));
        $this->assertStringStartsWith('recus/', $recu->fichier);
        $this->assertStringContainsString('private', config('filesystems.disks.local.root') ?? 'private');
        // Servi seulement par la route contrôlée.
        $this->get(route('recus.fichier', $recu))->assertOk();
        $this->post(route('etudiant.deconnexion'));
        $this->get(route('recus.fichier', $recu))->assertRedirect(route('etudiant.connexion'));
    }

    public function test_double_envoi_du_meme_fichier_refuse(): void
    {
        $contenu = UploadedFile::fake()->image('a.jpg', 300, 200);
        $this->deposer(['reference' => 'REF-1', 'fichier' => $contenu])->assertRedirect();
        $this->deposer(['reference' => 'REF-2', 'fichier' => $contenu])->assertSessionHasErrors('fichier');

        $this->assertSame(1, Recu::count());
        $this->assertCount(1, Storage::disk(Recu::DISQUE)->allFiles()); // pas de fichier orphelin
    }

    public function test_double_envoi_de_la_meme_reference_refuse_sans_tenir_compte_de_la_casse(): void
    {
        $this->deposer(['reference' => 'ref-abc 123'])->assertRedirect();
        $this->deposer(['reference' => 'REF-ABC 123', 'fichier' => UploadedFile::fake()->image('b.jpg', 310, 200)])->assertSessionHasErrors('fichier');
        $this->assertSame(1, Recu::count());
    }

    public function test_un_recu_rejete_peut_etre_redepose_corrige(): void
    {
        $this->deposer(['reference' => 'REF-R'])->assertRedirect();
        Recu::firstOrFail()->update(['statut' => 'rejete', 'motif_rejet' => 'Photo floue']);

        $this->deposer(['reference' => 'REF-R', 'fichier' => UploadedFile::fake()->image('nette.jpg', 640, 480)])->assertRedirect(route('etudiant.paiements'));
        $this->assertSame(2, Recu::count());
    }

    public function test_une_reference_deja_deposee_par_un_autre_etudiant_est_refusee_sans_rien_reveler(): void
    {
        $x = $this->autreEtudiant(); // REF-AUTRE est au nom de T-002

        $reponse = $this->deposer(['reference' => 'REF-AUTRE']);
        $reponse->assertSessionHasErrors('fichier');
        $message = session('errors')->first('fichier');
        $this->assertStringNotContainsString('T-002', $message);
        $this->assertStringNotContainsString('NomT-002', $message);
        $this->assertSame(0, Recu::where('etudiant_id', $this->etudiant->id)->count());
        $this->assertSame($x['recu']->id, Recu::where('reference', 'REF-AUTRE')->value('id'));
    }

    public function test_le_frais_choisi_doit_etre_l_un_de_ses_frais(): void
    {
        $x = $this->autreEtudiant();
        $connexeAutre = $this->connexe('Frais réservé', 50, ['auditoire_id' => null]);
        $tranche = $this->frais->tranches()->where('numero', 2)->first();

        $this->deposer(['frais' => "t:{$this->frais->id}:2", 'reference' => 'REF-T2'])->assertRedirect();
        $this->assertSame($tranche->id, Recu::where('reference', 'REF-T2')->value('tranche_id'));

        $this->deposer(['frais' => "c:{$connexeAutre->id}", 'reference' => 'REF-C', 'fichier' => UploadedFile::fake()->image('c.jpg', 200, 200)])->assertRedirect();
        $this->assertSame($connexeAutre->id, Recu::where('reference', 'REF-C')->value('frais_connexe_id'));

        // Un frais inventé, ou d'un autre auditoire, est refusé.
        $autreAuditoire = \App\Models\Auditoire::create(['faculte_id' => $this->faculte->id, 'intitule' => 'Licence 2', 'niveau' => 'L2']);
        $fraisAutre = $this->fraisPour($this->annee, $autreAuditoire, [100]);
        $this->deposer(['frais' => "t:{$fraisAutre->id}:1", 'reference' => 'REF-X', 'fichier' => UploadedFile::fake()->image('d.jpg', 200, 200)])->assertSessionHasErrors('fichier');
        $this->deposer(['frais' => 'c:999999', 'reference' => 'REF-Y', 'fichier' => UploadedFile::fake()->image('e.jpg', 200, 200)])->assertSessionHasErrors('fichier');
        $this->deposer(['frais' => 'nimporte quoi', 'reference' => 'REF-Z', 'fichier' => UploadedFile::fake()->image('f.jpg', 200, 200)])->assertSessionHasErrors('fichier');
        $this->assertSame(2, Recu::where('etudiant_id', $this->etudiant->id)->count());
    }

    public function test_un_recu_depose_est_traite_par_le_controle_des_recus_et_se_rapproche_par_sa_reference(): void
    {
        $this->deposer(['reference' => 'REF-LIEN', 'montant' => '400'])->assertRedirect();
        $recu = Recu::firstOrFail();

        // Le contrôle importe le paiement avec la référence du reçu : M3 rattache le reçu (aucun rapprochement dupliqué en M4).
        $p = \App\Models\Paiement::create(['montant' => 400, 'devise' => 'USD', 'date_paiement' => '2026-11-01', 'reference_banque' => 'BQ-LIEN', 'reference_origine' => 'REF-LIEN', 'source' => 'import_banque']);
        app(\App\Services\Rapprochement::class)->traiter($p);

        $this->assertSame('rapproche', $p->fresh()->statut_rapprochement);
        $this->assertSame($p->id, $recu->fresh()->paiement_id);
        $this->get(route('etudiant.paiements'))->assertSee('BQ-LIEN');
    }

    public function test_le_controle_voit_ce_que_l_etudiant_a_declare(): void
    {
        $this->deposer(['reference' => 'REF-VISU', 'montant' => '300', 'frais' => "t:{$this->frais->id}:2"])->assertRedirect();
        $recu = Recu::firstOrFail();

        $this->actingAs($this->utilisateur('controle_recus'));
        \Livewire\Livewire::test(\App\Filament\Resources\Recus\Pages\ListRecus::class)
            ->assertCanSeeTableRecords([$recu])
            ->assertSee('REF-VISU')->assertSee('300,00 USD')->assertSee('01/11/2026')->assertSee('Frais académiques – tranche 2');
    }

    public function test_les_roles_de_l_administration_ne_peuvent_pas_deposer(): void
    {
        foreach (['super_admin', 'controle_recus', 'scolarite'] as $role) {
            $this->actingAs($this->utilisateur($role));
            $this->deposer()->assertForbidden();
        }
        $this->assertSame(0, Recu::count());
    }

    public function test_le_depot_est_limite_en_nombre(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->deposer(['reference' => "REF-N$i", 'fichier' => UploadedFile::fake()->image("n$i.jpg", 100 + $i, 100)]);
        }
        $this->deposer(['reference' => 'REF-TROP', 'fichier' => UploadedFile::fake()->image('trop.jpg', 150, 100)])->assertStatus(429);
        $this->assertSame(12, Recu::count());
    }
}
