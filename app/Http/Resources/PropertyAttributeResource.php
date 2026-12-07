<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class PropertyAttributeResource extends ReferenceEntryResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'data_type' => $this->data_type->value,
            'unit' => $this->unit,
            'is_required' => $this->pivot->is_required,
            'is_filterable' => $this->pivot->is_filterable,
            'min_value' => $this->pivot->min_value,
            'max_value' => $this->pivot->max_value,
            'sort_order' => $this->pivot->sort_order,
            'options' => $this->data_type->hasOptions() ? AttributeOptionResource::collection($this->options) : [],
        ];
    }
}
