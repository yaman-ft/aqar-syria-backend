<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

class StoreOrganizationInvitationRequest extends EmailRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manageMembers', $this->route('organization'));

        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:255'],
            'role' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
            'organization_id' => ['prohibited', 'exclude'],
            'expires_at' => ['prohibited', 'exclude'],
        ];
    }
}
