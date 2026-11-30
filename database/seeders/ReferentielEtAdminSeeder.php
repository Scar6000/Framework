<?php

namespace Database\Seeders;

use App\Models\AnneeAcademique;
use App\Services\PromotionGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ReferentielEtAdminSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Filières
        $filieres = [
            ['code' => 'IG', 'nom' => 'Informatique de Gestion', 'is_active' => true],
            ['code' => 'GCO', 'nom' => 'Gestion Commerciale', 'is_active' => true],
            ['code' => 'GBA', 'nom' => 'Gestion des Banques et Assurances', 'is_active' => true],
            ['code' => 'GTL', 'nom' => 'Gestion des Transports et Logistiques', 'is_active' => true],
            ['code' => 'GFC', 'nom' => 'Gestion Financière et Comptable', 'is_active' => true],
            ['code' => 'STAT', 'nom' => 'Statistiques', 'is_active' => true],
            ['code' => 'PLAN', 'nom' => 'Planification', 'is_active' => true],
            ['code' => 'GRH', 'nom' => 'Gestion des Ressources Humaines', 'is_active' => true],
        ];

        foreach ($filieres as $filiere) {
            DB::table('filieres')->updateOrInsert(
                ['code' => $filiere['code']],
                array_merge($filiere, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        $codes = array_column($filieres, 'code');
        $obsoleteIds = DB::table('filieres')->whereNotIn('code', $codes)->pluck('id');
        $idsWithPvs = DB::table('pvs')
            ->join('promotions', 'promotions.id', '=', 'pvs.promotion_id')
            ->whereIn('promotions.filiere_id', $obsoleteIds)
            ->distinct()
            ->pluck('promotions.filiere_id');
        $deletableIds = $obsoleteIds->diff($idsWithPvs);

        DB::table('promotions')->whereIn('filiere_id', $deletableIds)->delete();
        DB::table('filieres')->whereIn('id', $deletableIds)->delete();
        DB::table('filieres')->whereIn('id', $idsWithPvs)->update(['is_active' => false]);

        // 2. Années académiques
        $annees = [
            [
                'libelle' => '2024-2025',
                'date_debut' => '2024-10-01',
                'date_fin' => '2025-07-31',
                'est_en_cours' => false,
            ],
            [
                'libelle' => '2025-2026',
                'date_debut' => '2025-10-01',
                'date_fin' => '2026-07-31',
                'est_en_cours' => true,
            ],
        ];

        foreach ($annees as $annee) {
            DB::table('annees_academiques')->updateOrInsert(
                ['libelle' => $annee['libelle']],
                array_merge($annee, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // 3. Niveaux
        $niveaux = [
            ['code' => 'L1', 'libelle' => 'Licence 1', 'ordre' => 1],
            ['code' => 'L2', 'libelle' => 'Licence 2', 'ordre' => 2],
            ['code' => 'L3', 'libelle' => 'Licence 3', 'ordre' => 3],
        ];

        foreach ($niveaux as $niveau) {
            DB::table('niveaux')->updateOrInsert(
                ['code' => $niveau['code']],
                array_merge($niveau, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        $niveauIds = DB::table('niveaux')->pluck('id', 'code');

        // 4. Semestres
        $semestres = [
            ['code' => 'S1', 'libelle' => 'Semestre 1', 'niveau_id' => $niveauIds['L1']],
            ['code' => 'S2', 'libelle' => 'Semestre 2', 'niveau_id' => $niveauIds['L1']],
            ['code' => 'S3', 'libelle' => 'Semestre 3', 'niveau_id' => $niveauIds['L2']],
            ['code' => 'S4', 'libelle' => 'Semestre 4', 'niveau_id' => $niveauIds['L2']],
            ['code' => 'S5', 'libelle' => 'Semestre 5', 'niveau_id' => $niveauIds['L3']],
            ['code' => 'S6', 'libelle' => 'Semestre 6', 'niveau_id' => $niveauIds['L3']],
        ];

        foreach ($semestres as $semestre) {
            DB::table('semestres')->updateOrInsert(
                ['code' => $semestre['code']],
                array_merge($semestre, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        $generateur = new PromotionGenerator;
        foreach (AnneeAcademique::query()->orderBy('libelle')->get() as $annee) {
            $generateur->generer($annee);
        }

        $igId = DB::table('filieres')->where('code', 'IG')->value('id');

        // 5. Utilisateurs de base (admin, scolarite, chef IG)
        $users = [
            [
                'nom' => 'ADMIN',
                'prenoms' => 'Système',
                'email' => 'admin@eneam.bj',
                'password' => Hash::make('Admin@2026'),
                'role' => 'admin',
                'filiere_id' => null,
                'is_active' => true,
                'must_change_password' => false,
            ],
            [
                'nom' => 'SCOLARITE',
                'prenoms' => 'Service',
                'email' => 'scolarite@eneam.bj',
                'password' => Hash::make('Scolarite@2026'),
                'role' => 'scolarite',
                'filiere_id' => null,
                'is_active' => true,
                'must_change_password' => false,
            ],
            [
                'nom' => 'CHEF_IG',
                'prenoms' => 'Département',
                'email' => 'chef.ig@eneam.bj',
                'password' => Hash::make('ChefIg@2026'),
                'role' => 'chef',
                'filiere_id' => $igId,
                'is_active' => true,
                'must_change_password' => false,
            ],
        ];

        foreach ($users as $user) {
            DB::table('users')->updateOrInsert(
                ['email' => $user['email']],
                array_merge($user, ['created_at' => now(), 'updated_at' => now()])
            );
        }
    }
}
