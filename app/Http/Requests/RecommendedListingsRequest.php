<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RecommendedListingsRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'preference_id' => 'sometimes|integer|between:1,999999999999999999',
            'page' => 'sometimes|integer|between:1,10000',
            'per_page' => 'sometimes|integer|between:1,50',
            'sort' => 'sometimes|in:match_score_desc',
            'rental_period' => ['sometimes', 'required', 'string', 'max:50', 'not_regex:/\x00/'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'Unsupported recommendation parameter.');
            }
        }];
    }
}
