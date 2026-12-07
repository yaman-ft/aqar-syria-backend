<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AttributeOptionResource extends ReferenceEntryResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'requires_client_confirmation' => $this->requires_client_confirmation];
    }
}
