<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use Illuminate\Database\Eloquent\Model;

class OrganizationInvitation extends Model
{
    protected $fillable = ['email', 'token_hash', 'invited_by_membership_id', 'expires_at'];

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
}
