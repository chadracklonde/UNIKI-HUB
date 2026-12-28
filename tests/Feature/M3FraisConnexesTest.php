<?php

namespace Tests\Feature;

use App\Filament\Resources\FraisConnexes\Pages\CreateFraisConnexe;
use App\Filament\Resources\FraisConnexes\Pages\ListFraisConnexes;
use App\Models\Auditoire;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\Faculte;
use App\Models\FraisConnexe;
use App\Services\SituationFinanciere;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Concerns\DonneesFinancieres;
use Tests\TestCase;

/** Frais connexes rattachés à la faculté et au département (décision de Chadrack). Données fictives uniquement. */
class M3FraisConnexesTest extends TestCase
{
    use DonneesFinancieres, RefreshDatabase;

    private Departement $dep1;
    private Departement $dep2;
    private Faculte $autreFaculte;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparerDonneesFinancieres();
        $this->dep1 = Departement::create(['faculte_id' => $this->faculte->id, 'nom' => 'Département A']);
        $this->dep2 = Departement::create(['faculte_id' => $this->faculte->id, 'nom' => 'Département B']);
        $this->autreFaculte = Faculte::create(['nom' => 'Autre faculté', 'sigle' => 'AF']);
    }

    /** Étudiant inscrit dans un auditoire du département donné (ou sans département) ; renvoie ses libellés de frais connexes. */
    private function connexesDe(?Departement $dep, ?Faculte $faculte = null): array
    {
        $auditoire = Auditoire::create(['faculte_id' => ($faculte ?? $this->faculte)->id, 'departement_id' => $dep?->id, 'intitule' => 'Auditoire '.uniqid(), 'niveau' => 'L1']);
        $e = Etudiant::create(['matricule' => 'D-'.uniqid(), 'nom' => 'Fictif', 'sexe' => 'M', 'statut' => 'inscrit']);
        $i = $this->inscrire($e, $this->annee, $auditoire);

        return array_column(app(SituationFinanciere::class)->pourInscription($i)['connexes'], 'libelle');
    }

    public function test_aucun_critere_le_frais_s_applique_a_tous(): void
    {
        $this->connexe('Carte', 20);

        $this->assertSame(['Carte'], $this->connexesDe($this->dep1));
        $this->assertSame(['Carte'], $this->connexesDe(null));
        $this->assertSame(['Carte'], $this->connexesDe(null, $this->autreFaculte));
    }

    public function test_par_faculte_seulement(): void
    {
        $this->connexe('Labo', 30, ['faculte_id' => $this->faculte->id]);

        $this->assertSame(['Labo'], $this->connexesDe($this->dep1));
        $this->assertSame(['Labo'], $this->connexesDe(null));
        $this->assertSame([], $this->connexesDe(null, $this->autreFaculte));
    }

    public function test_par_departement_seulement(): void
    {
        $this->connexe('Stage A', 40, ['departement_id' => $this->dep1->id]);

        $this->assertSame(['Stage A'], $this->connexesDe($this->dep1));
        $this->assertSame([], $this->connexesDe($this->dep2));
        $this->assertSame([], $this->connexesDe(null)); // auditoire sans département
    }

    public function test_faculte_et_departement_les_deux_criteres_doivent_correspondre(): void
    {
        $this->connexe('Stage A', 40, ['faculte_id' => $this->faculte->id, 'departement_id' => $this->dep1->id]);
        $autreDep = Departement::create(['faculte_id' => $this->autreFaculte->id, 'nom' => 'Autre département']);

        $this->assertSame(['Stage A'], $this->connexesDe($this->dep1));
        $this->assertSame([], $this->connexesDe($this->dep2));
        $this->assertSame([], $this->connexesDe($autreDep, $this->autreFaculte));
        $this->assertSame([], $this->connexesDe(null));
    }

    public function test_l_auditoire_reste_un_critere_facultatif(): void
    {
        $auditoire = $this->auditoire;
        $this->connexe('Mémoire L1', 50, ['auditoire_id' => $auditoire->id]);

        $this->assertSame(['Mémoire L1'], array_column($this->situationInscription()['connexes'], 'libelle'));
        $this->assertSame([], $this->connexesDe($this->dep1)); // autre auditoire
    }

    private function situationInscription(): array
    {
        return app(SituationFinanciere::class)->pourInscription($this->inscription->fresh());
    }

    public function test_un_departement_d_une_autre_faculte_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->connexe('Incohérent', 10, ['faculte_id' => $this->autreFaculte->id, 'departement_id' => $this->dep1->id]);
    }

    public function test_annee_cloturee_reste_verrouillee_pour_les_frais_connexes(): void
    {
        $c = $this->connexe('Stage A', 40, ['departement_id' => $this->dep1->id]);
        $this->annee->update(['cloturee' => true]);

        $this->expectException(RuntimeException::class);
        $c->fresh()->update(['departement_id' => $this->dep2->id]);
    }

    public function test_ecran_de_parametrage_liste_en_cascade_faculte_departement(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        Departement::create(['faculte_id' => $this->autreFaculte->id, 'nom' => 'Département étranger']);

        Livewire::test(CreateFraisConnexe::class)
            ->fillForm(['annee_academique_id' => $this->annee->id, 'faculte_id' => $this->faculte->id, 'libelle' => 'Stage A', 'montant' => 40, 'devise' => 'USD'])
            ->assertFormFieldExists('departement_id', fn ($champ) => $champ->getOptions() === [$this->dep1->id => 'Département A', $this->dep2->id => 'Département B'])
            ->fillForm(['departement_id' => $this->dep1->id])
            ->call('create')->assertHasNoFormErrors();

        $c = FraisConnexe::where('libelle', 'Stage A')->firstOrFail();
        $this->assertSame([$this->faculte->id, $this->dep1->id], [$c->faculte_id, $c->departement_id]);

        // Changer de faculté vide le département qui ne lui appartient plus.
        Livewire::test(CreateFraisConnexe::class)
            ->fillForm(['faculte_id' => $this->faculte->id, 'departement_id' => $this->dep1->id])
            ->fillForm(['faculte_id' => $this->autreFaculte->id])
            ->assertFormSet(['departement_id' => null]);
    }

    public function test_la_liste_montre_la_faculte_et_le_departement(): void
    {
        $this->actingAs($this->utilisateur('super_admin'));
        $c = $this->connexe('Stage A', 40, ['faculte_id' => $this->faculte->id, 'departement_id' => $this->dep1->id]);

        Livewire::test(ListFraisConnexes::class)->assertCanSeeTableRecords([$c])->assertSee('Département A');
    }
}
