<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VerificationRequest extends Model
{
    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class);
    }
}
