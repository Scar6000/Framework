<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutPv;
use App\Models\AnneeAcademique;
use App\Models\Filiere;
use App\Models\Promotion;
use App\Models\Pv;
use App\Models\User;
use Database\Seeders\ReferentielEtAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PvImportMasseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(ReferentielEtAdminSeeder::class);
    }

    private function user(Role $role): User
    {
        return User::create([
            'nom' => 'Test',
            'prenoms' => 'Import',
            'email' => uniqid().'@test.bj',
            'password' => 'password123',
            'role' => $role,
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    private function promotion(string $filiere = 'IG', string $niveau = 'L3'): Promotion
    {
        return Promotion::query()
            ->where('annee_academique_id', AnneeAcademique::where('libelle', '2025-2026')->value('id'))
            ->where('filiere_id', Filiere::where('code', $filiere)->value('id'))
            ->whereHas('semestre.niveau', fn ($q) => $q->where('code', $niveau))
            ->firstOrFail();
    }

    private function ligne(string $fichier, string $filiere = 'IG', string $niveau = 'L3'): array
    {
        return [
            'annee' => '2025-2026',
            'filiere' => $filiere,
            'niveau' => $niveau,
            'session' => 'normale',
            'date_deliberation' => now()->toDateString(),
            'president_jury' => 'Pr Test',
            'fichier' => UploadedFile::fake()->createWithContent($fichier, '%PDF-1.4 contenu de test'),
        ];
    }

    public function test_admin_peut_ouvrir_la_page_dimport(): void
    {
        $response = $this->actingAs($this->user(Role::Admin))->get(route('admin.pv.import'));

        $response->assertOk()
            ->assertViewIs('shared.pv.import');
    }

    public function test_agent_de_scolarite_peut_ouvrir_la_page_dimport(): void
    {
        $response = $this->actingAs($this->user(Role::Scolarite))->get(route('agent.pv.import'));

        $response->assertOk()
            ->assertViewIs('shared.pv.import');
    }

    public function test_admin_importe_plusieurs_pv_et_les_archive(): void
    {
        $response = $this->actingAs($this->user(Role::Admin))->postJson(route('admin.pv.import.store'), [
            'pvs' => [
                $this->ligne('pv-ig-l3.pdf'),
                $this->ligne('pv-ig-l2.pdf', 'IG', 'L2'),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.importes', 2);

        $this->assertDatabaseCount('pvs', 2);
        $this->assertDatabaseHas('pvs', [
            'reference' => 'PV-2026-IG-L3-001',
            'statut' => StatutPv::Archive->value,
            'session' => 'normale',
            'fichier_nom_original' => 'pv-ig-l3.pdf',
        ]);
        $this->assertDatabaseHas('pvs', [
            'reference' => 'PV-2026-IG-L2-001',
            'statut' => StatutPv::Archive->value,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'import_masse_pv']);

        $pv = Pv::where('reference', 'PV-2026-IG-L3-001')->firstOrFail();
        Storage::disk('local')->assertExists($pv->fichier_path);
    }

    public function test_agent_de_scolarite_peut_aussi_importer_un_pv(): void
    {
        $response = $this->actingAs($this->user(Role::Scolarite))->postJson(route('agent.pv.import.store'), [
            'pvs' => [$this->ligne('pv-scolarite.pdf')],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.importes', 1);

        $this->assertDatabaseCount('pvs', 1);
        $this->assertDatabaseHas('pvs', ['fichier_nom_original' => 'pv-scolarite.pdf']);
    }

    public function test_import_cree_une_annee_ancienne_et_la_promotion(): void
    {
        $ligne = $this->ligne('pv-1996.pdf');
        $ligne['annee'] = '1996-1997';

        $response = $this->actingAs($this->user(Role::Admin))->postJson(route('admin.pv.import.store'), [
            'pvs' => [$ligne],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.importes', 1);

        $this->assertDatabaseHas('annees_academiques', [
            'libelle' => '1996-1997',
            'date_debut' => '1996-10-01 00:00:00',
            'date_fin' => '1997-07-31 00:00:00',
            'est_en_cours' => false,
        ]);
        $this->assertDatabaseHas('pvs', [
            'reference' => 'PV-1997-IG-L3-001',
            'statut' => StatutPv::Archive->value,
        ]);
    }

    public function test_import_refuse_une_annee_non_consecutive(): void
    {
        $ligne = $this->ligne('pv-annee-invalide.pdf');
        $ligne['annee'] = '1996-1998';

        $response = $this->actingAs($this->user(Role::Admin))->postJson(route('admin.pv.import.store'), [
            'pvs' => [$ligne],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('pvs.0.annee');

        $this->assertDatabaseCount('pvs', 0);
        $this->assertDatabaseMissing('annees_academiques', ['libelle' => '1996-1998']);
    }

    public function test_import_refuse_une_ligne_sans_promotion_correspondante(): void
    {
        $ligne = $this->ligne('pv-m1.pdf');
        $ligne['niveau'] = 'M1';

        $response = $this->actingAs($this->user(Role::Admin))->postJson(route('admin.pv.import.store'), [
            'pvs' => [$ligne],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('pvs.0.niveau');

        $this->assertDatabaseCount('pvs', 0);
    }

    public function test_import_refuse_un_pv_deja_existant_pour_la_session(): void
    {
        $promotion = $this->promotion();
        $createur = $this->user(Role::Admin);

        Pv::create([
            'reference' => 'PV-EXISTANT',
            'promotion_id' => $promotion->id,
            'session' => 'normale',
            'date_deliberation' => now()->toDateString(),
            'president_jury' => 'Pr Test',
            'statut' => StatutPv::Archive,
            'created_by' => $createur->id,
            'fichier_path' => 'pv/existant.pdf',
            'fichier_nom_original' => 'existant.pdf',
            'fichier_mime' => 'application/pdf',
            'fichier_taille' => 10,
        ]);

        $response = $this->actingAs($createur)->postJson(route('admin.pv.import.store'), [
            'pvs' => [$this->ligne('pv-doublon.pdf')],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('pvs.0.session');

        $this->assertDatabaseCount('pvs', 1);
    }

    public function test_chef_de_departement_ne_peut_pas_importer(): void
    {
        $response = $this->actingAs($this->user(Role::Chef))->postJson(route('admin.pv.import.store'), [
            'pvs' => [$this->ligne('pv-chef.pdf')],
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('pvs', 0);
    }

    public function test_enregistrer_et_archiver_cree_un_pv_archive(): void
    {
        $promotion = $this->promotion();

        $response = $this->actingAs($this->user(Role::Admin))->postJson(route('admin.pv.store'), [
            'promotion_id' => $promotion->id,
            'session' => 'normale',
            'date_deliberation' => now()->toDateString(),
            'president_jury' => 'Pr Test',
            'action' => 'archive',
            'fichier' => UploadedFile::fake()->createWithContent('pv-archive.pdf', '%PDF-1.4 contenu de test'),
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('pvs', [
            'promotion_id' => $promotion->id,
            'statut' => StatutPv::Archive->value,
            'fichier_nom_original' => 'pv-archive.pdf',
        ]);
    }
}
