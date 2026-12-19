<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UploadPropertyMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manageMedia', $this->route('property'));

        return true;
    }

    public function rules(): array
    {
        $file = ['bail', 'file', 'max:'.config('property-media.max_kilobytes'), 'mimetypes:image/jpeg,image/png,image/webp'];

        return [
            'image' => ['required_without:images', 'prohibits:images', ...$file],
            'images' => ['required_without:image', 'prohibits:image', 'array', 'list', 'min:1', 'max:'.config('property-media.max_images')],
            'images.*' => ['required', ...$file],
            'alt_text' => ['nullable', 'string', 'max:300', 'not_regex:/\x00/'],
        ];
    }
}
