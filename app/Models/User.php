<?php

namespace App\Models;

use App\Enums\AccountCategory;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Enums\RegistrationIntent;
use App\Policies\TrustPolicy;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, Notifiable, SoftDeletes;

    public const ACTIVE = 'active';

    protected $attributes = ['status' => self::ACTIVE];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_verified' => 'boolean',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'registration_intent' => RegistrationIntent::class,
            'account_category' => AccountCategory::class,
        ];
    }

    protected $fillable = ['first_name', 'last_name', 'name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret'];

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && app(TrustPolicy::class)->platform($this, AuthorizationPermission::AccessAdminPanel);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE && ! $this->trashed();
    }

    public function accountCategory(): ?AccountCategory
    {
        if ($this->account_category instanceof AccountCategory) {
            return $this->account_category;
        }

        if ($this->registration_intent === RegistrationIntent::Owner || $this->hasRole(AuthorizationRole::PropertyOwner->value, AuthorizationRole::GUARD)) {
            return AccountCategory::Owner;
        }
        if ($this->registration_intent === RegistrationIntent::Seeker || $this->hasRole(AuthorizationRole::PropertySeeker->value, AuthorizationRole::GUARD)) {
            return AccountCategory::Seeker;
        }
        if ($this->registration_intent === RegistrationIntent::Company) {
            return $this->hasRole(AuthorizationRole::CompanyEmployee->value, AuthorizationRole::GUARD)
                ? AccountCategory::Employee : AccountCategory::Company;
        }
        if ($this->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD)) {
            return AccountCategory::WebsiteAdmin;
        }
        if (OrganizationMember::whereBelongsTo($this)->whereHas('roles', fn ($roles) => $roles
            ->where('name', AuthorizationRole::CompanyEmployee->value)->where('guard_name', AuthorizationRole::GUARD))->exists()) {
            return AccountCategory::Employee;
        }
        if (OrganizationMember::whereBelongsTo($this)->whereHas('roles', fn ($roles) => $roles
            ->where('name', AuthorizationRole::Developer->value)->where('guard_name', AuthorizationRole::GUARD))->exists()) {
            return AccountCategory::Developer;
        }
        if (OrganizationMember::whereBelongsTo($this)->whereHas('roles', fn ($roles) => $roles
            ->where('name', AuthorizationRole::CompanyAdmin->value)->where('guard_name', AuthorizationRole::GUARD))->exists()) {
            return AccountCategory::Company;
        }

        return null;
    }

    public function hasAccountConflict(): bool
    {
        $category = $this->accountCategory();
        $hasMembership = $this->organizations()->exists();
        $hasPersonalRole = $this->hasAnyRole([
            AuthorizationRole::PropertySeeker->value,
            AuthorizationRole::PropertyOwner->value,
        ], AuthorizationRole::GUARD);

        return match ($category) {
            AccountCategory::Seeker, AccountCategory::Owner, AccountCategory::WebsiteAdmin => $hasMembership,
            AccountCategory::Employee, AccountCategory::Company, AccountCategory::Developer => $hasPersonalRole,
            default => $hasMembership && ($hasPersonalRole || $this->hasRole(AuthorizationRole::WebsiteAdmin->value, AuthorizationRole::GUARD)),
        };
    }

    #[Scope]
    protected function emailMatches(Builder $query, string $email): void
    {
        $query->whereRaw('LOWER(TRIM(email)) = ?', [$email]);
    }

    public static function findByNormalizedEmail(string $email): ?self
    {
        $matches = self::query()->emailMatches($email)->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            $user->uuid ??= (string) Str::uuid7();
        });
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(PropertyPreference::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_members')
            ->withPivot(['membership_status', 'job_title', 'joined_at'])
            ->withTimestamps();
    }

    public function accountRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'name');
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id', 'uuid');
    }

    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'favorites', 'user_id', 'property_id', 'uuid')->withTimestamps();
    }

    public function company(): HasOne
    {
        return $this->hasOne(Company::class, 'user_id', 'uuid');
    }

    public function agent(): HasOne
    {
        return $this->hasOne(Agent::class, 'user_id', 'uuid');
    }

    public function developer(): HasOne
    {
        return $this->hasOne(Developer::class, 'user_id', 'uuid');
    }

    public function smartAlerts(): HasMany
    {
        return $this->hasMany(SmartAlert::class, 'user_id', 'uuid');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'user_id', 'uuid');
    }

    public function alertNotifications(): HasMany
    {
        return $this->hasMany(AlertNotification::class, 'user_id', 'uuid');
    }
}
