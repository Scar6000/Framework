<?php

namespace App\Services;

use App\Models\AnneeAcademique;
use App\Models\Filiere;
use App\Models\Promotion;
use App\Models\Semestre;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class PromotionResolver
{
    public function resoudre(string $annee, string $codeFiliere, string $codeNiveau): Promotion
    {
        $annees = AnneeAcademique::extraireAnnees($annee);

        if ($annees === null) {
            throw new InvalidArgumentException('Année académique invalide : '.$annee);
        }

        [$debut, $fin] = $annees;

        $anneeModele = AnneeAcademique::firstOrCreate(
            ['libelle' => $annee],
            [
                'date_debut' => $debut.'-10-01',
                'date_fin' => $fin.'-07-31',
                'est_en_cours' => false,
            ]
        );

        $filiere = Filiere::where('code', $codeFiliere)->firstOrFail();
        $semestre = Semestre::whereHas('niveau', fn (Builder $query): Builder => $query->where('code', $codeNiveau))
            ->orderBy('code')
            ->firstOrFail();

        return Promotion::firstOrCreate(
            [
                'annee_academique_id' => $anneeModele->id,
                'filiere_id' => $filiere->id,
                'semestre_id' => $semestre->id,
            ],
            [
                'est_attendue' => true,
                'date_limite' => null,
            ]
        );
    }
}
