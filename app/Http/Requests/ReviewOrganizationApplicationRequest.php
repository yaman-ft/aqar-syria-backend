<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReviewOrganizationApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-platform-admin');
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reason' => ['required_if:decision,reject', 'prohibited_unless:decision,reject', 'nullable', 'string', 'max:2000'],
        ];
    }
}
