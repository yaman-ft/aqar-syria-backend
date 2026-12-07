<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class CurrencyResource extends ReferenceEntryResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'symbol' => $this->symbol, 'decimal_places' => $this->decimal_places];
    }
}
