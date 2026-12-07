<?php

namespace App\Models;

use App\Authorization\RoleAuthorization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Enums\OrganizationStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    public const ACTIVE = OrganizationStatus::Active->value;

    public const EDITABLE_PROFILE_FIELDS = [
        'name_ar', 'name_en', 'description', 'established_year',
        'logo_url', 'cover_image_url', 'email', 'phone', 'whatsapp', 'website_url',
        'social_links', 'location_id', 'address', 'working_hours',
    ];

    protected $fillable = [
        ...self::EDITABLE_PROFILE_FIELDS,
        'created_by', 'organization_type', 'slug', 'status', 'registration_number', 'license_number',
    ];

    protected function casts(): array
    {
        return [
            'established_year' => 'integer',
            'social_links' => 'array',
            'working_hours' => 'array',
            'application_submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if (! $user->isActive() || ! $user->hasVerifiedEmail()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('status', self::ACTIVE)->whereHas('memberships', fn (Builder $memberships) => RoleAuthorization::whereAllows(
            $memberships->whereBelongsTo($user)->where('membership_status', OrganizationMember::ACTIVE),
            AuthorizationPermission::ViewOrganization,
            ...AuthorizationRole::membershipRoles(),
        ));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')->withPivot(['membership_status', 'job_title', 'joined_at'])->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }
}
