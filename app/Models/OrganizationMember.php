<?php

namespace App\Models;

use App\Enums\AuthorizationRole;
use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Traits\HasRoles;

class OrganizationMember extends Model
{
    use HasRoles;

    public const ACTIVE = MembershipStatus::Active->value;

    protected $fillable = ['user_id', 'job_title', 'membership_status', 'joined_at'];

    protected $table = 'organization_members';

    protected string $guard_name = AuthorizationRole::GUARD;

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'organization_id' => 'integer'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
