<?php

namespace App\Services;

use App\Enums\SessionPv;
use App\Enums\StatutPv;
use App\Models\Promotion;
use App\Models\Pv;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportPvMasseService
{
    public function __construct(private PromotionResolver $promotions) {}

    /**
     * @param  array<int, array{annee: string, filiere: string, niveau: string, session: string, date_deliberation: string, president_jury: string, fichier: UploadedFile}>  $lignes
     * @return array{importes: int, references: array<int, string>}
     */
    public function importer(array $lignes, User $createur): array
    {
        $chemins = [];

        try {
            return DB::transaction(function () use ($lignes, $createur, &$chemins): array {
                $references = [];

                foreach ($lignes as $ligne) {
                    $promotion = $this->promotions->resoudre(
                        $ligne['annee'],
                        $ligne['filiere'],
                        $ligne['niveau']
                    );

                    $session = SessionPv::from($ligne['session']);
                    $chemin = $ligne['fichier']->store(
                        'pv/'.$promotion->annee->libelle.'/'.$promotion->filiere->code,
                        config('pv.disk')
                    );
                    $chemins[] = $chemin;

                    $pv = Pv::create([
                        'reference' => $this->genererReference($promotion),
                        'promotion_id' => $promotion->id,
                        'session' => $session,
                        'date_deliberation' => $ligne['date_deliberation'],
                        'president_jury' => $ligne['president_jury'],
                        'statut' => StatutPv::Archive,
                        'created_by' => $createur->id,
                        'fichier_path' => $chemin,
                        'fichier_nom_original' => $ligne['fichier']->getClientOriginalName(),
                        'fichier_mime' => $ligne['fichier']->getMimeType(),
                        'fichier_taille' => $ligne['fichier']->getSize(),
                    ]);

                    ActivityLogger::log('creation_import_masse', $pv, null, [
                        'reference' => $pv->reference,
                        'promotion_id' => $pv->promotion_id,
                        'session' => $session->value,
                    ], $createur->id);

                    $references[] = $pv->reference;
                }

                ActivityLogger::log('import_masse_pv', null, null, [
                    'importes' => count($references),
                    'references' => $references,
                ], $createur->id);

                return ['importes' => count($references), 'references' => $references];
            });
        } catch (Throwable $exception) {
            foreach ($chemins as $chemin) {
                Storage::disk(config('pv.disk'))->delete($chemin);
            }

            throw $exception;
        }
    }

    private function genererReference(Promotion $promotion): string
    {
        $anneeFin = substr((string) $promotion->annee?->libelle, -4);
        $prefix = sprintf('PV-%s-%s-%s-', $anneeFin, $promotion->filiere->code, $promotion->semestre->niveau->code);
        $dernierNumero = Pv::withTrashed()
            ->where('reference', 'like', $prefix.'%')
            ->pluck('reference')
            ->map(fn (string $reference): int => (int) substr($reference, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($dernierNumero + 1), 3, '0', STR_PAD_LEFT);
    }
}
