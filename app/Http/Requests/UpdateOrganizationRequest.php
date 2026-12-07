<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

class UpdateOrganizationRequest extends OrganizationProfileRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('organization'));

        return true;
    }

    public function rules(): array
    {
        return [
            ...$this->profileRules(partial: true),
            'organization_type' => ['prohibited', 'exclude'],
            'registration_number' => ['prohibited', 'exclude'],
            'license_number' => ['prohibited', 'exclude'],
        ];
    }
}
