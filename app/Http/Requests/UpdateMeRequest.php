<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:100', 'not_regex:/\\x00/'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100', 'not_regex:/\\x00/'],
            'country_id' => ['nullable', 'integer:strict', Rule::exists('countries', 'id')->where('is_active', true)],
            'preferred_currency_id' => ['nullable', 'integer:strict', Rule::exists('currencies', 'id')->where('is_active', true)],
            'residence_location_id' => ['nullable', 'uuid'],
            'preferred_language' => ['sometimes', 'required', Rule::in(['ar', 'en'])],
            'preferred_contact_method' => ['nullable', Rule::in(['phone', 'whatsapp', 'email'])],
            'whatsapp_number' => ['nullable', 'string', 'regex:/^\\+?[0-9 ()-]{5,32}$/D'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'This field cannot be updated here.');
            }
        }];
    }
}
