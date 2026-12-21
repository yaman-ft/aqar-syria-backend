<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactRequestNote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'body'];
}
