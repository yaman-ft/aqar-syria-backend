<?php

namespace App\Http\Requests;

use App\Enums\PropertyAvailability;
use App\Enums\PropertyLocationVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SavePropertyRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($property = $this->route('property')) {
            Gate::authorize('update', $property);
        }

        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'organization_id' => $this->isMethod('POST') ? ['sometimes', 'nullable', 'integer:strict', 'min:1'] : ['missing'],
            'owner_id' => ['missing'],
            'owner_user_id' => ['missing'],
            'created_by' => ['missing'],
            'property_type_id' => [$required, 'required', 'integer:strict', 'min:1'],
            'location_id' => [$required, 'required', 'uuid'],
            'total_area' => [$required, 'required', 'numeric', 'decimal:0,2', 'between:0.01,9999999999.99'],
            'net_area' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:0.01,9999999999.99'],
            'private_address' => ['sometimes', 'nullable', 'string', 'max:500', 'not_regex:/\x00/'],
            'public_address' => ['sometimes', 'nullable', 'string', 'max:500', 'not_regex:/\x00/'],
            'private_latitude' => ['sometimes', 'nullable', 'numeric', 'decimal:0,6', 'between:-90,90'],
            'private_longitude' => ['sometimes', 'nullable', 'numeric', 'decimal:0,6', 'between:-180,180'],
            'public_latitude' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:-90,90'],
            'public_longitude' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:-180,180'],
            'location_visibility' => [$required, 'required', Rule::enum(PropertyLocationVisibility::class)],
            'availability_status' => [$required, 'required', Rule::enum(PropertyAvailability::class)],
            'attributes' => ['sometimes', 'array', 'list', 'max:100'],
            'attributes.*' => ['required', 'array:attribute_id,value'],
            'attributes.*.attribute_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'attributes.*.value' => ['present'],
            'amenity_ids' => ['sometimes', 'array', 'list', 'max:100'],
            'amenity_ids.*' => ['required', 'integer:strict', 'min:1', 'distinct'],
        ];
    }
}
