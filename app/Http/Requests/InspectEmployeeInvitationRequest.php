<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InspectEmployeeInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/']];
    }
}
