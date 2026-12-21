<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationDocument extends Model
{
    public $timestamps = false;

    protected $fillable = ['path', 'mime', 'size'];

    protected $hidden = ['path'];
}
