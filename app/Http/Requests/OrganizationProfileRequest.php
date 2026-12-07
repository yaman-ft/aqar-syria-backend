<?php

namespace App\Http\Requests;

use App\Models\Location;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class OrganizationProfileRequest extends FormRequest
{
    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    protected function profileRules(bool $partial = false): array
    {
        $nameRules = $partial ? ['sometimes', 'required', 'string', 'max:150'] : ['required', 'string', 'max:150'];
        $rules = [
            'name_ar' => $nameRules,
            'name_en' => $nameRules,
            'description' => ['nullable', 'string', 'max:5000'],
            'established_year' => ['nullable', 'integer', 'between:1000,'.now()->year],
            'logo_url' => ['nullable', 'url:https', 'max:2048'],
            'cover_image_url' => ['nullable', 'url:https', 'max:2048'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
            'website_url' => ['nullable', 'url:https', 'max:2048'],
            'social_links' => ['nullable', 'array:facebook,instagram,linkedin,x,youtube,tiktok'],
            'social_links.*' => ['required', 'url:https', 'max:2048'],
            'location_id' => ['bail', 'nullable', 'uuid', function (string $attribute, string $value, Closure $fail): void {
                if (! Location::publicReference()->whereKey(strtolower($value))->exists()) {
                    $fail('The selected location is unavailable.');
                }
            }],
            'address' => ['nullable', 'string', 'max:500'],
            'working_hours' => ['nullable', 'array:'.implode(',', self::DAYS)],
            'status' => ['prohibited', 'exclude'],
            'verification_status' => ['prohibited', 'exclude'],
            'created_by' => ['prohibited', 'exclude'],
            'role' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
        ];

        foreach (self::DAYS as $day) {
            $rules["working_hours.{$day}"] = ['nullable', 'array:opens_at,closes_at', 'required_array_keys:opens_at,closes_at'];
            $rules["working_hours.{$day}.*"] = ['required', 'date_format:H:i'];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $locationId = $this->input('location_id');

        if (is_string($locationId)) {
            $this->merge(['location_id' => strtolower($locationId)]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ($this->input('working_hours') ?? [] as $day => $hours) {
                    if ($hours !== null && $hours['opens_at'] >= $hours['closes_at']) {
                        $validator->errors()->add("working_hours.{$day}.closes_at", 'Closing time must be after opening time.');
                    }
                }
            },
        ];
    }
}
