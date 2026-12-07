<?php

namespace App\Models;

class Amenity extends ReferenceEntry
{
    protected $fillable = ['code', 'name_ar', 'name_en', 'sort_order', 'is_active', 'category'];
}
