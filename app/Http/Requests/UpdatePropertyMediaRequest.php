<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdatePropertyMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manageMedia', $this->route('property'));

        return true;
    }

    public function rules(): array
    {
        if ($this->routeIs('properties.media.reorder')) {
            return [
                'media_ids' => ['present', 'array', 'list', 'max:'.config('property-media.max_images')],
                'media_ids.*' => ['required', 'uuid', 'distinct:ignore_case'],
            ];
        }

        return ['alt_text' => ['present', 'nullable', 'string', 'max:300', 'not_regex:/\x00/']];
    }
}
