<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\Feature\Concerns\EspaceEtudiantOutils;
use Tests\TestCase;

/**
 * Accessibilité de l'espace étudiant : ce qui se vérifie côté serveur (langue, titres, landmarks, labels).
 * Le contraste, l'ordre de focus réel et le lecteur d'écran se vérifient dans un navigateur (voir docs/espace-etudiant.md).
 */
class M4AccessibiliteTest extends TestCase
{
    use DonneesFinancieres, EspaceEtudiantOutils, RefreshDatabase;

    /** @return array<string, string> titre de page => adresse */
    private function pagesConnectees(): array
    {
        return [
            'Ma fiche' => route('etudiant.accueil'),
            'Situation financière' => route('etudiant.situation'),
            'Paiements et reçus' => route('etudiant.paiements'),
            'Déposer un reçu' => route('etudiant.deposer'),
            'Mot de passe' => route('etudiant.mot-de-passe'),
        ];
    }

    private function connecte(): void
    {
        $this->preparerDonneesFinancieres();
        $this->avecCompte($this->etudiant);
        $this->seConnecter('T-001');
    }

    public function test_chaque_page_declare_la_langue_francaise_un_titre_unique_et_les_landmarks(): void
    {
        $this->connecte();
        $titres = [];
        $pages = ['Connexion' => route('etudiant.connexion')] + $this->pagesConnectees();
        // La connexion se consulte sans session.
        $this->post(route('etudiant.deconnexion'));
        $titres['Connexion'] = $this->get($pages['Connexion'])->assertOk()->getContent();
        $titres['Mot de passe oublié'] = $this->get(route('etudiant.oublie'))->assertOk()->getContent();
        $titres['Nouveau mot de passe'] = $this->get(route('etudiant.reinitialisation', str_repeat('a', 64)))->assertOk()->getContent();
        $this->seConnecter('T-001');
        foreach ($this->pagesConnectees() as $nom => $url) {
            $titres[$nom] = $this->get($url)->assertOk()->getContent();
        }

        $vus = [];
        foreach ($titres as $nom => $html) {
            $this->assertStringContainsString('<html lang="fr">', $html, $nom);
            $this->assertSame(1, preg_match_all('#<title>(.*?)</title>#su', $html, $m), $nom);
            $this->assertStringContainsString($nom, $m[1][0], "Titre de la page « {$nom} »");
            $this->assertNotContains($m[1][0], $vus, "Titre en double : {$m[1][0]}");
            $vus[] = $m[1][0];
            $this->assertSame(1, preg_match_all('#<h1[ >]#', $html), "Un seul h1 sur « {$nom} »");
            $this->assertSame(1, preg_match_all('#<main[ >]#', $html), "Un seul main sur « {$nom} »");
            $this->assertStringContainsString('<a class="saut" href="#contenu">', $html, "Lien d'évitement sur « {$nom} »");
            $this->assertStringContainsString('<footer class="pied">', $html, "Le pied de page est un landmark sur « {$nom} »");
            $this->assertStringContainsString('name="viewport"', $html);
        }
    }

    public function test_le_menu_est_un_repere_nomme_et_marque_la_page_courante(): void
    {
        $this->connecte();
        $html = $this->get(route('etudiant.situation'))->getContent();

        $this->assertStringContainsString('<nav class="menu" aria-label="Navigation de l\'espace étudiant">', $html);
        $this->assertSame(1, preg_match_all('#aria-current="page"#', $html));
        $this->assertMatchesRegularExpression('#aria-current="page"\s*>Situation financière</a>#', $html);
    }

    public function test_chaque_champ_de_formulaire_a_un_label_lie(): void
    {
        $this->connecte();
        $formulaires = [route('etudiant.deposer'), route('etudiant.mot-de-passe')];
        $this->post(route('etudiant.deconnexion'));
        $pages = [
            $this->get(route('etudiant.connexion'))->getContent(),
            $this->get(route('etudiant.oublie'))->getContent(),
            $this->get(route('etudiant.reinitialisation', str_repeat('a', 64)))->getContent(),
        ];
        $this->seConnecter('T-001');
        foreach ($formulaires as $url) {
            $pages[] = $this->get($url)->getContent();
        }

        $champs = 0;
        foreach ($pages as $html) {
            preg_match_all('#<(input|select|textarea)\b[^>]*>#', $html, $balises);
            foreach ($balises[0] as $balise) {
                if (preg_match('#type="(hidden|submit)"#', $balise)) {
                    continue;
                }
                $champs++;
                $this->assertSame(1, preg_match('#\bid="([^"]+)"#', $balise, $id), "Champ sans id : {$balise}");
                $this->assertStringContainsString('for="'.$id[1].'"', $html, "Aucun label pour #{$id[1]}");
                $this->assertSame(1, preg_match_all('#\bid="'.preg_quote($id[1], '#').'"#', $html), "id en double : {$id[1]}");
            }
        }
        $this->assertGreaterThanOrEqual(10, $champs);
    }

    public function test_les_champs_en_erreur_sont_signales_aux_technologies_d_assistance(): void
    {
        $this->preparerDonneesFinancieres();

        // Connexion : champ marqué invalide et message relié au champ.
        $html = $this->from(route('etudiant.connexion'))->followingRedirects()->post(route('etudiant.connexion.envoyer'), ['matricule' => '', 'mot_de_passe' => ''])->getContent();
        $this->assertStringContainsString('aria-invalid="true" aria-describedby="e-matricule"', $html);
        $this->assertStringContainsString('id="e-matricule"', $html);

        // Mot de passe oublié et nouveau mot de passe : idem.
        $html = $this->from(route('etudiant.oublie'))->followingRedirects()->post(route('etudiant.oublie.envoyer'), ['matricule' => ''])->getContent();
        $this->assertStringContainsString('aria-invalid="true" aria-describedby="e-matricule"', $html);
        $html = $this->from(route('etudiant.reinitialisation', str_repeat('a', 64)))->followingRedirects()
            ->post(route('etudiant.reinitialisation.envoyer', str_repeat('a', 64)), ['matricule' => 'T-001', 'nouveau_mot_de_passe' => 'court', 'nouveau_mot_de_passe_confirmation' => 'court'])->getContent();
        $this->assertStringContainsString('aria-describedby="e-nouveau"', $html);

        // Changement de mot de passe : idem.
        $this->avecCompte($this->etudiant);
        $this->seConnecter('T-001');
        $html = $this->from(route('etudiant.mot-de-passe'))->followingRedirects()->post(route('etudiant.mot-de-passe.changer'), [
            'mot_de_passe_actuel' => 'faux', 'nouveau_mot_de_passe' => 'court', 'nouveau_mot_de_passe_confirmation' => 'court',
        ])->getContent();
        $this->assertStringContainsString('aria-describedby="e-nouveau"', $html);
        $this->assertStringContainsString('id="e-nouveau"', $html);

        // Dépôt : le résumé annoncé (role="alert") renvoie vers chaque champ fautif.
        $html = $this->from(route('etudiant.deposer'))->followingRedirects()->post(route('etudiant.deposer.envoyer'), ['reference' => '', 'montant' => ''])->getContent();
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('<a href="#reference">', $html);
        $this->assertMatchesRegularExpression('#id="reference"[^>]*aria-invalid="true"#', $html);
    }

    public function test_depot_sans_piece_renvoie_vers_le_champ_et_le_marque_invalide(): void
    {
        $this->connecte();

        $html = $this->from(route('etudiant.deposer'))->followingRedirects()->post(route('etudiant.deposer.envoyer'), ['reference' => 'R', 'montant' => '1', 'devise' => 'USD', 'date_recu' => '2026-11-01'])->getContent();

        $this->assertStringContainsString('<a href="#fichier">', $html);
        $this->assertMatchesRegularExpression('#id="fichier"[^>]*aria-invalid="true"#', $html);
        $this->assertStringContainsString('aria-describedby="aide-photo"', $html);
        $this->assertStringContainsString('aria-describedby="aide-fichier"', $html);
    }
}
