<?php

namespace App\Http\Requests;

use App\Authorization\AccountCompatibility;
use App\Enums\OrganizationType;
use Illuminate\Support\Facades\Auth;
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

    public function authorize(): bool
    {
        return AccountCompatibility::canApplyForOrganization(Auth::guard('web')->user());
    }
}
