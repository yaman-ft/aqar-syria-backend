<?php

namespace App\Http\Requests;

class ForgotPasswordRequest extends EmailRequest
{
    public function rules(): array
    {
        return ['email' => ['required', 'email', 'max:255']];
    }
}
