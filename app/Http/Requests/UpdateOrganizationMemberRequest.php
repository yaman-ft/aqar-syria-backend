<?php

namespace App\Http\Requests;

use App\Enums\AuthorizationRole;
use App\Enums\MembershipStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateOrganizationMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manageMember', [$this->route('organization'), $this->route('membership')]);

        return true;
    }

    public function rules(): array
    {
        return [
            'membership_status' => ['sometimes', 'required', Rule::enum(MembershipStatus::class)],
            'job_title' => ['nullable', 'string', 'max:150'],
            'role' => ['sometimes', 'required', Rule::enum(AuthorizationRole::class)->only(AuthorizationRole::managedMembershipRoles())],
            'permissions' => ['prohibited', 'exclude'],
            'user_id' => ['prohibited', 'exclude'],
            'organization_id' => ['prohibited', 'exclude'],
        ];
    }
}
