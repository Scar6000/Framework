<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnneeAcademique extends Model
{
    use Auditable;

    protected $table = 'annees_academiques';

    protected $fillable = ['libelle', 'date_debut', 'date_fin', 'est_en_cours'];

    protected $casts = [
        'date_debut' => 'date',
        'date_fin' => 'date',
        'est_en_cours' => 'boolean',
    ];

    public static function enCours(): ?self
    {
        return static::where('est_en_cours', true)->first();
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    public static function extraireAnnees(string $libelle): ?array
    {
        if (! preg_match('/^(\d{4})-(\d{4})$/', $libelle, $correspondances)) {
            return null;
        }

        $debut = (int) $correspondances[1];
        $fin = (int) $correspondances[2];

        return $fin === $debut + 1 ? [$debut, $fin] : null;
    }

    public static function estLibelleValide(string $libelle): bool
    {
        return static::extraireAnnees($libelle) !== null;
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class, 'annee_academique_id');
    }
}
