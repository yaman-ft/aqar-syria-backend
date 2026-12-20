<?php

namespace App\Models;

use App\Enums\AttributeDataType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PreferenceAttribute extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'property_preference_id'];

    protected function casts(): array
    {
        return ['value_integer' => 'integer', 'upper_integer' => 'integer', 'value_boolean' => 'boolean', 'value_decimal' => 'decimal:3', 'upper_decimal' => 'decimal:3'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(PropertyAttribute::class, 'attribute_id');
    }

    public function options(): BelongsToMany
    {
        return $this->belongsToMany(AttributeOption::class, 'preference_attribute_options');
    }

    public function criterion(): array
    {
        $type = AttributeDataType::from($this->operand_type);
        if ($type->hasOptions()) {
            $ids = $this->options->modelKeys();
            $value = $this->operator === 'eq' ? $ids[0] : $ids;
        } else {
            $value = $this->getAttribute('value_'.$type->value);
            if ($this->operator === 'between') {
                $value = ['min' => $value, 'max' => $this->getAttribute('upper_'.$type->value)];
            }
        }

        return ['attribute_id' => $this->attribute_id, 'operator' => $this->operator, 'importance' => $this->importance, 'value' => $value];
    }
}
