<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Auditable, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'nom', 'prenoms', 'email', 'password', 'role', 'filiere_id',
        'is_active', 'must_change_password', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class);
    }

    public function pvsCrees(): HasMany
    {
        return $this->hasMany(Pv::class, 'created_by');
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isScolarite(): bool
    {
        return $this->role === Role::Scolarite;
    }

    public function isChef(): bool
    {
        return $this->role === Role::Chef;
    }

    public function roleKey(): string
    {
        return match ($this->role) {
            Role::Admin => 'admin',
            Role::Scolarite => 'agent',
            Role::Chef => 'chef',
        };
    }

    public function isAgent(): bool
    {
        return $this->isScolarite();
    }

    public function departementFilieres(): array
    {
        if (! $this->isChef()) {
            return [];
        }

        $code = $this->relationLoaded('filiere') ? $this->filiere?->code : $this->filiere()->value('code');

        foreach (config('ui-roles.departements', []) as $codes) {
            if (in_array($code, $codes, true)) {
                return $codes;
            }
        }

        return $code !== null && $code !== '' ? [$code] : [];
    }

    public function departementName(): string
    {
        if ($this->isAgent()) {
            return 'Service des examens';
        }

        if ($this->isChef()) {
            $code = $this->relationLoaded('filiere') ? $this->filiere?->code : $this->filiere()->value('code');

            foreach (config('ui-roles.departements', []) as $nom => $codes) {
                if (in_array($code, $codes, true)) {
                    return $nom;
                }
            }
        }

        return 'Administration générale';
    }

    public function displayName(): string
    {
        $first = strtok(trim((string) $this->prenoms), " \t\n");

        return trim((in_array($first, ['Dr', 'Pr', 'Mme', 'M.'], true) ? $first : '').' '.$this->nom);
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->prenoms.' '.(string) $this->nom)) ?: [];
        $words = array_values(array_filter($words, fn (string $word): bool => ! in_array($word, ['Dr', 'Pr', 'Mme', 'M.'], true)));
        $initials = '';

        foreach ([$words[0] ?? '', end($words) ?: ''] as $word) {
            if ($word !== '') {
                $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            }
        }

        return $initials;
    }

    public function getNomCompletAttribute(): string
    {
        return trim($this->nom.' '.$this->prenoms);
    }

    protected $appends = ['nom_complet'];
}
