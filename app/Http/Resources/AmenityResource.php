<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AmenityResource extends ReferenceEntryResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'category' => $this->category];
    }
}
