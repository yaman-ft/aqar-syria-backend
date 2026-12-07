<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class PropertyTypeAttribute extends Pivot
{
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_filterable' => 'boolean',
            'min_value' => 'decimal:3',
            'max_value' => 'decimal:3',
        ];
    }
}
