<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PropertyType extends ReferenceEntry
{
    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(PropertyAttribute::class, 'property_type_attributes', 'property_type_id', 'attribute_id')
            ->using(PropertyTypeAttribute::class)
            ->withPivot(['is_required', 'is_visible', 'is_filterable', 'min_value', 'max_value', 'sort_order']);
    }
}
