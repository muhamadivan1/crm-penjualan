<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property Role $role
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'email', 'password', 'role', 'department', 'phone', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function isManager(): bool
    {
        return $this->role === Role::Manager;
    }

    public function isSales(): bool
    {
        return $this->role === Role::Sales;
    }

    /** @return HasMany<Deal, $this> */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class, 'owner_id');
    }

    /** @return HasMany<SalesTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(SalesTarget::class);
    }

    /** Cek apakah pengguna memiliki salah satu peran yang disebut. */
    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Pengguna aktif dengan peran tertentu (untuk mengirim notifikasi). */
    public function scopeActiveWithRole(Builder $query, Role ...$roles): Builder
    {
        return $query->where('is_active', true)->whereIn('role', array_map(fn (Role $r) => $r->value, $roles));
    }
}
