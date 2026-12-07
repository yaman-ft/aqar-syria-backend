<?php

namespace App\Models;

use App\Enums\AttributeDataType;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyAttribute extends ReferenceEntry
{
    protected $table = 'attributes';

    protected $fillable = ['code', 'name_ar', 'name_en', 'sort_order', 'is_active', 'data_type', 'unit'];

    protected function casts(): array
    {
        return [...parent::casts(), 'data_type' => AttributeDataType::class];
    }

    public function options(): HasMany
    {
        return $this->hasMany(AttributeOption::class, 'attribute_id');
    }
}
