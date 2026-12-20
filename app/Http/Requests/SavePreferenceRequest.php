<?php

namespace App\Http\Requests;

use App\Enums\ListingPurpose;
use App\Enums\PreferenceImportance;
use App\Enums\PreferenceOperator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePreferenceRequest extends FormRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150', 'not_regex:/\x00/'],
            'purpose' => [$presence, 'required', Rule::enum(ListingPurpose::class)],
            'property_type_id' => [$presence, 'required', 'integer:strict', 'min:1'],
            'location_ids' => [$presence, 'required', 'array', 'list', 'min:1'],
            'location_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'currency_id' => ['nullable', 'integer:strict', 'min:1'],
            'min_price' => ['nullable', 'decimal:0,2', 'between:0,999999999999.99'],
            'max_price' => ['nullable', 'decimal:0,2', 'between:0,999999999999.99'],
            'min_area' => ['nullable', 'decimal:0,2', 'between:0,9999999999.99'],
            'max_area' => ['nullable', 'decimal:0,2', 'between:0,9999999999.99'],
            'notes' => ['nullable', 'string', 'max:4000', 'not_regex:/\\x00/'],
            'move_in_date' => ['nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'is_active' => ['sometimes', 'boolean:strict'],
            'amenities' => ['sometimes', 'array', 'list'],
            'amenities.*' => ['array:amenity_id,importance'],
            'amenities.*.amenity_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'amenities.*.importance' => ['sometimes', 'required', Rule::enum(PreferenceImportance::class)],
            'attributes' => ['sometimes', 'array', 'list'],
            'attributes.*' => ['array:attribute_id,operator,value,importance'],
            'attributes.*.attribute_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'attributes.*.operator' => ['required', Rule::enum(PreferenceOperator::class)],
            'attributes.*.value' => ['present'],
            'attributes.*.importance' => ['sometimes', 'required', Rule::enum(PreferenceImportance::class)],
            'id' => 'missing', 'user_id' => 'missing', 'owner_user_id' => 'missing', 'organization_id' => 'missing',
            'is_default' => 'missing', 'onboarding_completed_at' => 'missing',
        ];
    }
}
