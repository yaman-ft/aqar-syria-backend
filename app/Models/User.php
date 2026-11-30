<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_verified' => 'boolean',
            'last_login_at' => 'datetime',
            'deleted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected $fillable = ['first_name', 'last_name', 'name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            $user->uuid ??= (string) Str::uuid7();
        });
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
