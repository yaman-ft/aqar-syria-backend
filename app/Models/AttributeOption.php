<?php

namespace App\Models;

class AttributeOption extends ReferenceEntry
{
    protected $fillable = ['code', 'name_ar', 'name_en', 'sort_order', 'is_active', 'requires_client_confirmation'];

    protected function casts(): array
    {
        return [...parent::casts(), 'requires_client_confirmation' => 'boolean'];
    }
}
