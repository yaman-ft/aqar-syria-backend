<?php

namespace App\Actions;

use App\Enums\AttributeDataType as Type;
use App\Models\PropertyType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PreferenceCriteria
{
    public function prepare(PropertyType $type, array $criteria, bool $public = false): array
    {
        $definitions = $type->attributes()->active()->wherePivot('is_filterable', true)->when($public, fn ($query) => $query->where('property_type_attributes.is_visible', true))->with('options')->get()->keyBy('id');
        $rows = [];
        foreach ($criteria as $index => $item) {
            $path = "attributes.$index";
            $definition = $definitions->get($item['attribute_id']);
            if (! $definition) {
                throw ValidationException::withMessages(["$path.attribute_id" => 'Choose a filterable attribute of the selected type.']);
            }
            $kind = $definition->data_type;
            $operator = $item['operator'];
            $allowed = match ($kind) {
                Type::Integer, Type::Decimal, Type::Date => ['eq', 'gte', 'lte', 'between'],
                Type::SingleSelect => ['eq', 'in'],
                Type::MultiSelect => ['in'],
                default => ['eq'],
            };
            if (! in_array($operator, $allowed, true)) {
                throw ValidationException::withMessages(["$path.operator" => 'Unsupported operator for this data type.']);
            }
            $value = $item['value'];
            $fields = ['operand_type' => $kind->value, 'attribute_id' => $definition->id, 'operator' => $operator, 'importance' => $item['importance'] ?? 'preferred'];
            $options = [];
            if ($kind->hasOptions()) {
                $rules = $operator === 'in' ? ['required', 'array', 'list', 'min:1', 'max:100'] : ['required', 'integer:strict'];
                Validator::make(['attributes' => [$index => ['value' => $value]]], ["$path.value" => $rules, "$path.value.*" => ['integer:strict', 'distinct']])->validate();
                $options = (array) $value;
                if (array_diff($options, $definition->options->where('is_active', true)->modelKeys())) {
                    throw ValidationException::withMessages(["$path.value" => 'Every option must be active and belong to the attribute.']);
                }
            } else {
                $range = $operator === 'between';
                if ($range && (! is_array($value) || count($value) !== 2 || ! isset($value['min'],$value['max']))) {
                    throw ValidationException::withMessages(["$path.value" => 'Supply min and max.']);
                }
                $rules = $kind->scalarRules();
                foreach ($range ? ['value' => $value['min'], 'upper' => $value['max']] : ['value' => $value] as $column => $bound) {
                    Validator::make(['attributes' => [$index => ['value' => $bound]]], ["$path.value" => $rules])->validate();
                    if (in_array($kind, [Type::Integer, Type::Decimal], true) &&
                        (($definition->pivot->min_value !== null && $bound < $definition->pivot->min_value) ||
                        ($definition->pivot->max_value !== null && $bound > $definition->pivot->max_value))) {
                        throw ValidationException::withMessages(["$path.value" => 'Value outside catalog bounds.']);
                    }
                    $fields[$column.'_'.$kind->value] = $bound;
                }
                if ($range && $value['min'] > $value['max']) {
                    throw ValidationException::withMessages(["$path.value" => 'Minimum exceeds maximum.']);
                }
            }
            $rows[] = [$fields, $options];
        }

        return $rows;
    }
}
