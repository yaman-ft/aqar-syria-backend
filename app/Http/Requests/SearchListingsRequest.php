<?php

namespace App\Http\Requests;

use App\Models\Amenity;
use App\Models\Location;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SearchListingsRequest extends FormRequest
{
    public function validationData(): array
    {
        $data = $this->query();
        if (array_key_exists('attributes', $data)) {
            $json = $data['attributes'];
            $data['attributes'] = is_string($json) && strlen($json) <= 8192 ? json_decode($json, true, 12) : null;
        }

        return $data;
    }

    public function rules(): array
    {
        $id = ['bail', 'integer', 'between:1,999999999999999999'];
        $rules = [
            'keyword' => ['string', 'max:100', 'not_regex:/\x00/'],
            'purpose' => [Rule::in(['sale', 'rent'])],
            'property_type_id' => [...$id, Rule::exists('property_types', 'id')->where('is_active', true)],
            'country_id' => [...$id, Rule::exists('countries', 'id')->where('is_active', true)],
            'currency_id' => [...$id, Rule::exists('currencies', 'id')->where('is_active', true)],
            'rental_period' => ['string', 'max:50', 'not_regex:/\x00/'],
            'availability_status' => [Rule::in(['available'])],
            'location_id' => ['uuid'], 'location_ids' => ['array', 'list', 'min:1', 'max:12'],
            'location_ids.*' => ['uuid', 'distinct:ignore_case'],
            'amenity_ids' => ['array', 'list', 'min:1', 'max:20'], 'amenity_ids.*' => [...$id, 'distinct'],
            'attributes' => ['array', 'list', 'min:1', 'max:12'],
            'attributes.*' => ['array:attribute_id,operator,value'],
            'attributes.*.attribute_id' => ['required', 'integer:strict', 'distinct'],
            'attributes.*.operator' => ['required', 'string', 'max:8'],
            'attributes.*.value' => ['present'],
            'sort' => [Rule::in(['newest', 'oldest', 'price_asc', 'price_desc', 'area_asc', 'area_desc'])],
            'page' => ['integer', 'between:1,10000'], 'per_page' => ['integer', 'between:1,50'],
        ];
        foreach (['min_price', 'max_price', 'min_area', 'max_area'] as $key) {
            $rules[$key] = ['bail', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];
        }
        if ($this->routeIs('listings.map')) {
            unset($rules['page'], $rules['per_page']);
            foreach (['north', 'south', 'east', 'west'] as $key) {
                $bound = in_array($key, ['north', 'south']) ? 90 : 180;
                $rules[$key] = ['bail', 'required', 'regex:/^-?\d{1,3}(?:\.\d{1,12})?$/D', 'numeric', "between:-$bound,$bound"];
            }
            $rules['limit'] = ['integer', 'between:1,200'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $filters = $v->getData();
            foreach (array_diff(array_keys($filters), array_keys($this->rules())) as $key) {
                $v->errors()->add($key, 'Unsupported filter.');
            }
            foreach (['price', 'area'] as $unit) {
                $minimum = $filters['min_'.$unit] ?? null;
                $maximum = $filters['max_'.$unit] ?? null;
                if ($minimum !== null && $maximum !== null && BigDecimal::of($minimum)->isGreaterThan($maximum)) {
                    $v->errors()->add('max_'.$unit, 'Maximum is below minimum.');
                }
            }

            $price = isset($filters['min_price']) || isset($filters['max_price']) || str_starts_with($filters['sort'] ?? '', 'price_');
            $purpose = $filters['purpose'] ?? null;
            if ($price && ! isset($filters['currency_id'])) {
                $v->errors()->add('currency_id', 'Choose a currency.');
            }
            if ($price && $purpose === null) {
                $v->errors()->add('purpose', 'Choose sale or rent to compare prices.');
            }
            if ($price && $purpose === 'rent' && ! isset($filters['rental_period'])) {
                $v->errors()->add('rental_period', 'Choose a rental period.');
            }
            if (isset($filters['rental_period']) && $purpose !== 'rent') {
                $v->errors()->add('purpose', 'Select rent with a rental period.');
            }
            if (isset($filters['attributes']) && ! isset($filters['property_type_id'])) {
                $v->errors()->add('property_type_id', 'Select a type for attribute filters.');
            }
            $locations = $filters['location_ids'] ?? [];
            if (isset($filters['location_id'])) {
                $locations[] = $filters['location_id'];
            }
            $locations = array_unique(array_map('strtolower', $locations));
            if (count($locations) > 12 || ($locations && Location::query()->publicReference()->whereKey($locations)->count() !== count($locations))) {
                $v->errors()->add('location_ids', 'Choose up to 12 available locations.');
            }
            $ids = $filters['amenity_ids'] ?? [];
            if ($ids && Amenity::query()->active()->whereKey($ids)->count() !== count($ids)) {
                $v->errors()->add('amenity_ids', 'Unavailable amenity.');
            }
            if ($this->routeIs('listings.map') && ($filters['north'] <= $filters['south'] || $filters['east'] <= $filters['west'])) {
                $v->errors()->add('north', 'Bounds must have positive height and width.');
            }
        }];
    }
}
