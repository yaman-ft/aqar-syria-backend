<?php

namespace App\Http\Requests;

use App\Enums\AuthorizationRole;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends EmailRequest
{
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
            'password' => ['required', 'confirmed', Password::defaults()],
            'account_type' => ['required', Rule::in(array_keys(AuthorizationRole::registrationMap()))],
        ];
    }
}
