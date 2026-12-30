<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationInvitation extends Model
{
    protected $fillable = ['email', 'token_hash', 'invited_by_membership_id', 'expires_at', 'delivery_confirmed_at'];

    protected $hidden = ['token_hash'];

    protected $attributes = ['status' => InvitationStatus::Pending->value];

    protected function casts(): array
    {
        return [
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
            'delivery_confirmed_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
