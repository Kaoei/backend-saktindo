<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\HasCustomCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasCustomCode;

    public const CODE_PREFIX = 'USR';

    public $incrementing = false;
    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'role',
        'password',
        'group',
        'email_verified_at',
    ];

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_TEKNISI = 'teknisi';
    public const ROLE_SALES = 'sales';
    public const ROLE_FINANCE = 'finance';
    public const ROLE_GUDANG = 'gudang';
    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_ADMIN,
        self::ROLE_TEKNISI,
        self::ROLE_SALES,
        self::ROLE_FINANCE,
        self::ROLE_GUDANG,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_TEKNISI => 'Teknisi',
            self::ROLE_SALES => 'Sales',
            self::ROLE_FINANCE => 'Finance',
            self::ROLE_GUDANG => 'Gudang',
            default => ucfirst(str_replace('_', ' ', $this->role ?? 'User')),
        };
    }

    public function hasAnyRole(array $roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function hasRole(string|array $role): bool
    {
        if (is_array($role)) {
            return $this->hasAnyRole($role);
        }

        $normalized = str_replace('-', '_', $role);

        return $this->role === $role || $this->role === $normalized;
    }

    /**
     * Check if user is authorized to confirm/record Finance invoice payments.
     */
    public function canConfirmPayment(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPER_ADMIN,
            self::ROLE_ADMIN,
            self::ROLE_FINANCE,
        ]);
    }

    /**
     * Relationship to the roles table (via slug).
     */
    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Role::class, 'role', 'slug');
    }

    /**
     * Check if this user's role has a given permission.
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->role === self::ROLE_SUPER_ADMIN) {
            return true;
        }

        $role = $this->roleModel
            ?? \App\Models\Role::where('slug', $this->role)
                ->orWhere('slug', str_replace('-', '_', (string) $this->role))
                ->orWhere('slug', str_replace('_', '-', (string) $this->role))
                ->first();

        if ($role) {
            return $role->hasPermission($permission);
        }

        // Fallback default permissions for system roles when role model is not in database
        return match ($this->role) {
            self::ROLE_GUDANG => in_array($permission, [
                'dashboard', 'suppliers.view',
                'rak.view', 'rak.create', 'rak.edit', 'rak.delete',
                'inbound.view', 'inbound.create', 'inbound.edit', 'inbound.delete',
                'gudang_product.view', 'gudang_product.create', 'gudang_product.delete',
                'warehouse_task.view', 'warehouse_task.create', 'warehouse_task.edit', 'warehouse_task.delete', 'warehouse_task.process', 'warehouse_task.complete',
                'outbound.view', 'outbound.create', 'outbound.print', 'outbound.delete',
                'stock_card.view', 'stock_card.export',
            ], true),
            default => false,
        };
    }

    /**
     * Check if this user's role has any of the given permissions.
     */
    public function hasAnyPermission(array $permissions): bool
    {
        if ($this->role === self::ROLE_SUPER_ADMIN) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }
}
