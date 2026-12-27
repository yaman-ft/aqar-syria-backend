<?php

namespace App\Http\Requests;

use App\Enums\ContactRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ContactRequestInput extends FormRequest
{
    public function rules(): array
    {
        $id = ['integer', 'between:1,999999999999999999'];

        return match ($this->route()->getName()) {
            'contacts.store' => [
                'listing_id' => ['required', ...$id],
                'message' => ['required', 'string', 'min:5', 'max:1000', 'not_regex:/[\x00-\x08\x0B\x0C\x0E-\x1F]/u'],
                'contact_method' => ['required', Rule::in(['email'])],
                'share_contact' => ['required', 'boolean:strict', 'accepted'],
            ],
            'contacts.status' => ['status' => ['required', Rule::enum(ContactRequestStatus::class)->except(ContactRequestStatus::New)]],
            'contacts.notes' => ['body' => ['required', 'string', 'max:1000', 'not_regex:/\x00/']],
            'contacts.inbox' => [
                'status' => [Rule::enum(ContactRequestStatus::class)], 'listing_id' => $id, 'organization_id' => $id,
                'page' => ['integer', 'between:1,10000'], 'per_page' => ['integer', 'between:1,50'],
            ],
            'favorites.status' => [
                'listing_ids' => ['required', 'array', 'list', 'min:1', 'max:50'],
                'listing_ids.*' => ['required', ...$id, 'distinct'],
            ],
            'contacts.sent', 'favorites.index' => [
                'page' => ['integer', 'between:1,10000'], 'per_page' => ['integer', 'between:1,50'],
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff(array_keys($validator->getData()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'This field is not accepted.');
            }
        }];
    }
}
