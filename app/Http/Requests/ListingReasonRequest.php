<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ListingReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->routeIs('listings.admin.*')) {
            Gate::authorize('access-platform-admin');
        } else {
            Gate::authorize('manage', $this->route('listing'));
        }

        return true;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500', 'not_regex:/\x00/']];
    }
}
