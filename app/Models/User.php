<?php

namespace App\Models;

use App\Enums\AuthorizationPermission;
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
