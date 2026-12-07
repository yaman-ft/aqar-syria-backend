<?php

namespace App\Http\Requests;

use App\Enums\OrganizationType;
use Illuminate\Validation\Rule;

class StoreOrganizationApplicationRequest extends OrganizationProfileRequest
{
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            'organization_type' => ['required', Rule::enum(OrganizationType::class)],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'license_number' => ['nullable', 'string', 'max:100'],
        ];
    }
}
