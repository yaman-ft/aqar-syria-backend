<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactRequestStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'from_status', 'to_status'];
}
