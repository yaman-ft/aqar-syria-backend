<?php

namespace App\Http\Requests;

use App\Enums\ListingPurpose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->isMethod('PATCH')) {
            Gate::authorize('update', $this->route('listing'));
        }

        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'property_id' => $this->isMethod('POST') ? ['required', 'uuid'] : ['missing'],
            'organization_id' => ['missing'],
            'created_by' => ['missing'],
            'slug' => ['missing'],
            'publication_status' => ['missing'],
            'published_at' => ['missing'],
            'expires_at' => ['missing'],
            'title' => [$required, 'required', 'string', 'max:160', 'not_regex:/\x00/'],
            'description' => [$required, 'required', 'string', 'max:10000', 'not_regex:/\x00/'],
            'purpose' => [$required, 'required', Rule::enum(ListingPurpose::class)],
            'advertiser_relationship' => [$required, 'required', 'string', 'max:100', 'not_regex:/\x00/'],
            'price' => ['bail', $required, 'required', 'numeric', 'decimal:0,2', 'between:0.01,999999999999.99'],
            'currency_id' => [$required, 'required', 'integer:strict', 'min:1', 'max:999999999999999999'],
            'is_negotiable' => ['sometimes', 'boolean:strict'],
            'rental_period' => ['nullable', 'string', 'max:50', 'not_regex:/\x00/'],
            'security_deposit' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'between:0,999999999999.99'],
            'payment_method' => ['nullable', 'string', 'max:100', 'not_regex:/\x00/'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'not_regex:/\x00/'],
            'contact_whatsapp' => ['nullable', 'string', 'max:40', 'not_regex:/\x00/'],
        ];
    }
}
