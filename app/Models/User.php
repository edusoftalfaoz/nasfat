<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use App\Models\Branch;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Attendance;
use App\Models\Noticeboard;
use Illuminate\Notifications\Notifiable;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable  implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
 
    use HasFactory, Notifiable;

    /** @var Collection<int,string>|null */
    protected ?Collection $resolvedPermissions = null;


    public function getFilamentAvatarUrl(): ?string
    {
        $passport = is_array($this->passport) ? Arr::first($this->passport) : $this->passport;

        return filled($passport) ? asset($passport) : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            // Staff: super admins, or anyone who has been granted at least one permission.
            'admin' => $this->isSuperAdmin() || $this->permissionNames()->isNotEmpty(),
            // Students: anyone with a student record.
            'student' => $this->student()->exists(),
            default => true,
        };
    }

    /* ---------------------------------------------------------------------
     |  Roles & permissions
     | ------------------------------------------------------------------- */

    /** Super admins (the legacy `is_admin` flag) bypass every permission check. */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    /** Permissions granted directly to this user (on top of those inherited from roles). */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user');
    }

    /** All permission names this user holds, from roles and direct grants. Memoised per instance. */
    public function permissionNames(): Collection
    {
        if ($this->resolvedPermissions !== null) {
            return $this->resolvedPermissions;
        }

        if (! $this->exists) {
            return $this->resolvedPermissions = collect();
        }

        $viaRoles = DB::table('permissions')
            ->join('permission_role', 'permission_role.permission_id', '=', 'permissions.id')
            ->join('role_user', 'role_user.role_id', '=', 'permission_role.role_id')
            ->where('role_user.user_id', $this->getKey())
            ->pluck('permissions.name');

        $direct = DB::table('permissions')
            ->join('permission_user', 'permission_user.permission_id', '=', 'permissions.id')
            ->where('permission_user.user_id', $this->getKey())
            ->pluck('permissions.name');

        return $this->resolvedPermissions = $viaRoles->merge($direct)->unique()->values();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isSuperAdmin() || $this->permissionNames()->contains($permission);
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission(trim($permission))) {
                return true;
            }
        }

        return false;
    }

    /** Forget the memoised permission list (call after changing roles/grants in the same request). */
    public function flushPermissionCache(): void
    {
        $this->resolvedPermissions = null;
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function student()
    {
        return $this->hasOne(Student::class);
    }
    public function teacher()
    {
        return $this->hasOne(Teacher::class);
    }
    public function class()
    {
        return $this->belongsTo(SchoolClass::class, 'student_class');
    }

    public function noticeboard(){
        return $this->hasMany(Noticeboard::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    
    protected $fillable = [
        'name',               // Name of the user
        'email',              // Email of the user
        'email_verified_at',  // Timestamp when the user's email is verified
        'address',            // Address of the user
        'passport',           // Passport information (stored as JSON)
        'role_id',            // Foreign key for role
        'password',           // Password for the user
        'branch_id',          // Foreign key for branch
        'student_class',      // Class of the user
        'is_admin',           // Flag indicating if the user is an admin
    ];
    

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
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
            'passport' => 'array',
            'is_admin' => 'boolean',
        ];
    }
}
