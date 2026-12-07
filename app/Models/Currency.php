<?php

namespace App\Models;

class Currency extends ReferenceEntry
{
    protected $fillable = ['code', 'name_ar', 'name_en', 'sort_order', 'is_active', 'symbol', 'decimal_places'];

    protected function casts(): array
    {
        return [...parent::casts(), 'decimal_places' => 'integer'];
    }
}
