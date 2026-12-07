<?php

namespace App\Http\Requests;

use App\Enums\LocationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexLocationsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $parentId = $this->input('parent_id');

        if (is_string($parentId)) {
            $this->merge(['parent_id' => strtolower($parentId)]);
        }
    }

    public function rules(): array
    {
        return [
            'country_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'parent_id' => ['sometimes', 'required', 'uuid'],
            'type' => ['sometimes', 'required', Rule::enum(LocationType::class)],
            'page' => ['sometimes', 'required', 'integer', 'between:1,10000'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ];
    }
}
