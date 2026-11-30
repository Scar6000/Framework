<?php

namespace App\Http\Requests;

use App\Enums\SessionPv;
use App\Models\AnneeAcademique;
use App\Models\Pv;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ImportPvMasseRequest extends PvRequest
{
    protected function pv(): ?Pv
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        $lignes = collect($this->input('pvs', []))
            ->map(function (mixed $ligne): mixed {
                if (! is_array($ligne)) {
                    return $ligne;
                }

                foreach (['annee', 'filiere', 'niveau', 'session', 'date_deliberation', 'president_jury'] as $cle) {
                    if (is_string($ligne[$cle] ?? null)) {
                        $ligne[$cle] = trim($ligne[$cle]);
                    }
                }

                if (is_string($ligne['session'] ?? null)) {
                    $ligne['session'] = mb_strtolower($ligne['session']);
                }

                return $ligne;
            })
            ->all();

        $this->merge(['pvs' => $lignes]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'pvs' => ['required', 'array', 'min:1', 'max:100'],
            'pvs.*.annee' => [
                'required',
                'string',
                'max:9',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && ! AnneeAcademique::estLibelleValide($value)) {
                        $fail('L’année académique doit être au format AAAA-AAAA avec une année consécutive.');
                    }
                },
            ],
            'pvs.*.filiere' => ['required', 'string', Rule::exists('filieres', 'code')],
            'pvs.*.niveau' => ['required', 'string', Rule::exists('niveaux', 'code')],
            'pvs.*.session' => ['required', Rule::enum(SessionPv::class)],
            'pvs.*.date_deliberation' => ['required', 'date', 'before_or_equal:today'],
            'pvs.*.president_jury' => ['required', 'string', 'max:150'],
            'pvs.*.fichier' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'mimetypes:application/pdf,image/jpeg,image/png',
                'max:'.config('pv.upload_max_ko', 20480),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lignes = $this->input('pvs', []);
            if (! is_array($lignes)) {
                return;
            }

            $cles = [];

            foreach ($lignes as $index => $ligne) {
                if (! is_array($ligne)) {
                    continue;
                }

                $cles[$index] = implode('|', [
                    (string) ($ligne['annee'] ?? ''),
                    (string) ($ligne['filiere'] ?? ''),
                    (string) ($ligne['niveau'] ?? ''),
                    (string) ($ligne['session'] ?? ''),
                ]);
            }

            $existantes = Pv::query()
                ->join('promotions', 'promotions.id', '=', 'pvs.promotion_id')
                ->join('annees_academiques', 'annees_academiques.id', '=', 'promotions.annee_academique_id')
                ->join('filieres', 'filieres.id', '=', 'promotions.filiere_id')
                ->join('semestres', 'semestres.id', '=', 'promotions.semestre_id')
                ->join('niveaux', 'niveaux.id', '=', 'semestres.niveau_id')
                ->get([
                    'annees_academiques.libelle as annee',
                    'filieres.code as filiere',
                    'niveaux.code as niveau',
                    'pvs.session',
                ])
                ->keyBy(fn (Pv $pv): string => $pv->annee.'|'.$pv->filiere.'|'.$pv->niveau.'|'.$pv->session->value);

            $vues = [];

            foreach ($cles as $index => $cle) {
                if (isset($vues[$cle])) {
                    $validator->errors()->add(
                        "pvs.$index.session",
                        'Ce PV apparaît plusieurs fois dans la liste.'
                    );

                    continue;
                }

                $vues[$cle] = true;

                if ($existantes->has($cle)) {
                    $validator->errors()->add(
                        "pvs.$index.session",
                        'Un PV existe déjà pour cette promotion et cette session.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'pvs.*.fichier.mimes' => 'Le scan doit être un PDF ou une image (jpg, png).',
            'pvs.*.fichier.max' => 'Le scan est trop volumineux.',
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'pvs' => 'liste des PV',
            'pvs.*.annee' => 'année académique',
            'pvs.*.filiere' => 'filière',
            'pvs.*.niveau' => 'niveau',
            'pvs.*.session' => 'session',
            'pvs.*.date_deliberation' => 'date de délibération',
            'pvs.*.president_jury' => 'président du jury',
            'pvs.*.fichier' => 'scan du PV',
        ] + parent::attributes();
    }
}
