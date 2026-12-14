<?php

namespace App\Actions;

use App\Enums\AttributeDataType;
use App\Models\Amenity;
use App\Models\AttributeOption;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveProperty
{
    public const RELATIONS = ['attributeValues.selectedOptions', 'amenities'];

    public function execute(User $user, array $data, ?Property $existing = null): Property
    {
        return DB::transaction(function () use ($user, $data, $existing): Property {
            if ($existing === null) {
                $organization = isset($data['organization_id'])
                    ? Organization::query()->lockForUpdate()->findOrFail($data['organization_id'])
                    : null;
                Gate::forUser($user)->authorize('create', [Property::class, $organization]);
                $property = new Property;
                $property->forceFill([
                    'created_by' => $user->id,
                    'owner_user_id' => $organization === null ? $user->id : null,
                    'organization_id' => $organization?->id,
                ]);
            } else {
                $property = $existing->lockForMutation();
                Gate::forUser($user)->authorize('update', $property);
            }

            $previousType = $property->property_type_id;
            $replaceAttributes = array_key_exists('attributes', $data);
            $property->forceFill(Arr::except($data, ['organization_id', 'attributes', 'amenity_ids']));
            $changesType = (int) $previousType !== (int) $property->property_type_id;

            if ($existing !== null && $changesType && ! $replaceAttributes && $property->attributeValues()->exists()) {
                throw ValidationException::withMessages(['attributes' => 'Supply replacement attributes when changing the property type.']);
            }

            $this->validateFields($property);
            $attributes = $data['attributes'] ?? $property->attributeValues()->with('selectedOptions')->get()
                ->map(fn ($value) => ['attribute_id' => $value->attribute_id, 'value' => $value->value()])->all();
            $values = $this->validateAttributes($property, $attributes);

            if (isset($data['amenity_ids']) && Amenity::query()->active()->whereKey($data['amenity_ids'])->count() !== count($data['amenity_ids'])) {
                throw ValidationException::withMessages(['amenity_ids' => 'Every amenity must exist and be active.']);
            }

            if ($replaceAttributes && $existing !== null) {
                $property->attributeValues()->delete();
            }
            $property->save();

            if ($replaceAttributes) {
                foreach ($values as [$fields, $options]) {
                    $value = $property->attributeValues()->create($fields);
                    $value->selectedOptions()->attach($options, ['attribute_id' => $value->attribute_id]);
                }
            }

            if (isset($data['amenity_ids'])) {
                $property->amenities()->sync($data['amenity_ids']);
            }

            return $property->refresh()->load(self::RELATIONS);
        }, attempts: 3);
    }

    private function validateFields(Property $property): void
    {
        $errors = [];
        if (! $property->property_type_id || ! PropertyType::query()->active()->whereKey($property->property_type_id)->exists()) {
            $errors['property_type_id'] = 'Select an active property type.';
        }

        if (($property->created_by !== null || $property->isDirty('location_id'))
            && ! Location::query()->publicReference()->whereKey($property->location_id)->exists()) {
            $errors['location_id'] = 'Select an active reference location.';
        }

        if ($property->total_area === null) {
            $errors['total_area'] = 'The total area is required.';
        }
        if ($property->net_area !== null && $property->net_area > $property->total_area) {
            $errors['net_area'] = 'The net area must be at most the total area.';
        }

        foreach (['private', 'public'] as $visibility) {
            if (($property->{"{$visibility}_latitude"} === null) !== ($property->{"{$visibility}_longitude"} === null)) {
                $errors["{$visibility}_latitude"] = 'Supply both coordinates or clear both.';
            }
        }

        if ($property->public_latitude !== null && $property->private_latitude !== null
            && $property->public_latitude == $property->private_latitude
            && $property->public_longitude == $property->private_longitude) {
            $errors['public_latitude'] = 'Public coordinates must differ from the exact coordinates.';
        }
        if ($property->private_address !== null && $property->public_address !== null
            && str_contains(mb_strtolower($property->public_address), mb_strtolower($property->private_address))) {
            $errors['public_address'] = 'The public address must not contain the exact address.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function validateAttributes(Property $property, array $input): array
    {
        $definitions = PropertyType::findOrFail($property->property_type_id)->attributes()
            ->active()->with('options')->get()->keyBy('id');
        $provided = collect($input)->keyBy('attribute_id');
        $errors = [];
        $result = [];

        foreach ($definitions as $id => $definition) {
            if ($definition->pivot->is_required && ! $provided->has($id)) {
                $errors['attributes'][] = "The {$definition->code} attribute is required.";
            }
        }

        foreach ($input as $index => $item) {
            $definition = $definitions->get($item['attribute_id']);
            if ($definition === null) {
                $errors["attributes.{$index}.attribute_id"][] = 'The attribute must be active and belong to this property type.';

                continue;
            }

            $type = $definition->data_type;
            $value = $item['value'];
            $column = match ($type) {
                AttributeDataType::Integer => 'value_integer',
                AttributeDataType::Decimal => 'value_decimal',
                AttributeDataType::Boolean => 'value_boolean',
                AttributeDataType::Text => 'value_text',
                AttributeDataType::Date => 'value_date',
                AttributeDataType::SingleSelect => 'attribute_option_id',
                AttributeDataType::MultiSelect => null,
            };
            $rules = match ($type) {
                AttributeDataType::Integer => ['required', 'integer:strict'],
                AttributeDataType::Decimal => ['required', 'numeric', 'decimal:0,3', 'between:-999999999999.999,999999999999.999'],
                AttributeDataType::Boolean => ['required', 'boolean:strict'],
                AttributeDataType::Text => ['required', 'string', 'max:4000', 'not_regex:/\x00/'],
                AttributeDataType::Date => ['required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
                AttributeDataType::SingleSelect => ['required', 'integer:strict', 'min:1'],
                AttributeDataType::MultiSelect => ['required', 'array', 'list', 'max:100'],
            };
            $validationRules = ['value' => $rules];
            if ($type === AttributeDataType::MultiSelect) {
                $validationRules['value.*'] = ['required', 'integer:strict', 'min:1', 'distinct'];
            }
            $validator = Validator::make(['value' => $value], $validationRules);
            $key = "attributes.{$index}.value";

            if ($validator->fails()) {
                $errors[$key] = $validator->errors()->all();

                continue;
            }
            if (in_array($type, [AttributeDataType::Integer, AttributeDataType::Decimal], true)
                && (($definition->pivot->min_value !== null && $value < $definition->pivot->min_value)
                    || ($definition->pivot->max_value !== null && $value > $definition->pivot->max_value))) {
                $errors[$key][] = 'The value is outside the limits for this property type.';

                continue;
            }
            if ($type->hasOptions()) {
                $activeOptions = $definition->options->filter(fn (AttributeOption $option) => $option->is_active)->modelKeys();
                if (array_diff((array) $value, $activeOptions) !== []) {
                    $errors[$key][] = 'Every option must be active and belong to this attribute.';

                    continue;
                }
            }

            $fields = [
                'property_type_id' => $property->property_type_id,
                'attribute_id' => $definition->id,
                'data_type' => $type,
            ];
            if ($column !== null) {
                $fields[$column] = $type === AttributeDataType::Boolean ? (bool) $value : $value;
            }

            $result[] = [$fields, $column === null ? $value : []];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }
}
