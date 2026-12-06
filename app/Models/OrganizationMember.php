<?php

namespace App\Models;

use App\Enums\AuthorizationRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Traits\HasRoles;

class OrganizationMember extends Model
{
    use HasRoles;

    public const ACTIVE = 'active';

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
