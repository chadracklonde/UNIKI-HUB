<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AvatarLocal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La police du panneau est hébergée dans l'application : aucun domaine externe de polices ou d'avatars. */
class PoliceLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_de_connexion_du_panneau_charge_la_police_locale_et_aucun_service_externe(): void
    {
        $html = $this->get('/admin/login')->assertOk()->getContent();

        $this->assertStringContainsString('/fonts/plus-jakarta-sans/plus-jakarta-sans.css', $html);
        $this->assertStringContainsString("--font-family: 'Plus Jakarta Sans'", $html);
        foreach (['fonts.bunny.net', 'fonts.googleapis.com', 'fonts.gstatic.com', 'ui-avatars.com'] as $domaine) {
            $this->assertStringNotContainsString($domaine, $html);
        }
    }

    public function test_la_feuille_de_police_ne_reference_que_des_fichiers_woff2_presents_et_sans_url_externe(): void
    {
        $dossier = public_path('fonts/plus-jakarta-sans');
        $css = file_get_contents($dossier.'/plus-jakarta-sans.css');

        $this->assertStringNotContainsString('http', $css);
        $this->assertSame(0, preg_match('/format\((?!woff2)/', $css), 'Seul le format woff2 est autorisé');
        preg_match_all('#url\(\./([^)]+)\)#', $css, $m);
        $this->assertCount(8, $m[1]); // latin et latin étendu × 400, 500, 600, 700
        $poids = 0;
        foreach ($m[1] as $fichier) {
            $this->assertStringEndsWith('.woff2', $fichier);
            $this->assertFileExists("{$dossier}/{$fichier}");
            $poids += filesize("{$dossier}/{$fichier}");
        }
        $this->assertLessThan(100 * 1024, $poids, 'Poids total des polices');
        $this->assertStringContainsString('font-display: swap', $css); // texte lisible tout de suite, police système en repli
        $this->assertFileExists($dossier.'/OFL.txt'); // licence SIL OFL 1.1 conservée avec les fichiers
    }

    public function test_l_avatar_par_defaut_est_genere_localement(): void
    {
        $utilisateur = User::factory()->make(['name' => 'Jeanne Fictive']);
        $adresse = (new AvatarLocal)->get($utilisateur);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $adresse);
        $this->assertStringContainsString('>JF<', base64_decode(substr($adresse, strlen('data:image/svg+xml;base64,'))));
    }
}
