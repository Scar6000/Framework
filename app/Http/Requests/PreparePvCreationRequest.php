<?php

namespace App\Http\Requests;

use App\Models\AnneeAcademique;
use App\Models\Pv;
use Closure;
use Illuminate\Validation\Rule;

class PreparePvCreationRequest extends PvRequest
{
    protected function pv(): ?Pv
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['annee', 'niveau'] as $cle) {
            if (is_string($this->input($cle))) {
                $this->merge([$cle => trim($this->input($cle))]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'filiere_id' => ['required', 'integer', 'exists:filieres,id'],
            'annee' => [
                'required',
                'string',
                'max:9',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && ! AnneeAcademique::estLibelleValide($value)) {
                        $fail('L’année académique doit être au format AAAA-AAAA avec une année consécutive.');
                    }
                },
            ],
            'niveau' => ['required', 'string', Rule::exists('niveaux', 'code')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'filiere_id' => 'filière',
            'annee' => 'année académique',
            'niveau' => 'niveau',
        ] + parent::attributes();
    }
}
