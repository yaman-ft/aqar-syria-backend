<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends ReferenceEntry
{
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }
}
