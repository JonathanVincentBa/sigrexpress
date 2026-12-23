<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $id_persona
 * @property int|null $id_sucursal
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string $estado
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'id_persona', 'id_sucursal', 'estado'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    /**
     * Sucursal asignada al usuario.
     *
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'id_sucursal', 'id_sucursal');
    }

    public function isBranchRestricted(): bool
    {
        return ! empty($this->id_sucursal) && ! $this->isAdministrator() && ! $this->isDigitador();
    }

    public function isDigitador(): bool
    {
        return $this->hasAnyRole(['Digitador', 'digitador', 'DIGITADOR', 'Diguitador', 'diguitador', 'DIGUITADOR']) && ! $this->isAdministrator();
    }

    public function isAdministrator(): bool
    {
        return $this->hasAnyRole(['Super Admin', 'Administrador']);
    }

    public function isSecretary(): bool
    {
        return $this->hasAnyRole(['Secretaria', 'secretaria', 'SECRETARIA']) && ! $this->isAdministrator();
    }

    public function canManageGuidesAcrossBranches(): bool
    {
        return $this->isAdministrator() || $this->hasAnyRole(['Secretaria', 'secretaria', 'SECRETARIA']);
    }

    /**
     * @return HasMany<Acceso, $this>
     */
    public function accesos(): HasMany
    {
        return $this->hasMany(Acceso::class, 'id_user', 'id');
    }

    /**
     * @return HasMany<Cabecera, $this>
     */
    public function cabeceras(): HasMany
    {
        return $this->hasMany(Cabecera::class, 'id_users', 'id');
    }
}
