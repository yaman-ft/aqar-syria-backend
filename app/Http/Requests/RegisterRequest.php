<?php

namespace App\Http\Requests;

use App\Enums\AuthorizationRole;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends EmailRequest
{
    public function authorize(): bool
    {
        abort_if(Auth::guard('web')->check() || $this->session()->has('admin.panel_user'), 409, 'Sign out before registering.');

        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['bail', 'required', 'email:rfc', 'max:255', function (string $attribute, string $value, Closure $fail): void {
                if (User::withTrashed()->emailMatches($value)->exists()) {
                    $fail('validation.unique')->translate();
                }
            }],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'confirmed', Password::defaults(), 'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9\s]/u'],
            'account_type' => ['required', Rule::in(array_keys(AuthorizationRole::registrationMap()))],
        ];
    }
}
