<?php

namespace App\Models;

use App\Enums\AttributeDataType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PropertyAttributeValue extends Model
{
    protected $table = 'property_attributes';

    public $timestamps = false;

    protected $fillable = [
        'property_type_id', 'attribute_id', 'data_type', 'value_integer', 'value_decimal',
        'value_boolean', 'value_text', 'value_date', 'attribute_option_id',
    ];

    protected function casts(): array
    {
        return [
            'data_type' => AttributeDataType::class,
            'value_integer' => 'integer',
            'value_decimal' => 'decimal:3',
            'value_boolean' => 'boolean',
        ];
    }

    public function selectedOptions(): BelongsToMany
    {
        return $this->belongsToMany(AttributeOption::class, 'property_attribute_options', 'property_attribute_id');
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(PropertyAttribute::class, 'attribute_id');
    }

    public function selectedOption(): BelongsTo
    {
        return $this->belongsTo(AttributeOption::class, 'attribute_option_id');
    }

    public function value(): mixed
    {
        return match ($this->data_type) {
            AttributeDataType::Integer => $this->value_integer,
            AttributeDataType::Decimal => $this->value_decimal,
            AttributeDataType::Boolean => $this->value_boolean,
            AttributeDataType::Text => $this->value_text,
            AttributeDataType::Date => $this->value_date,
            AttributeDataType::SingleSelect => $this->attribute_option_id,
            AttributeDataType::MultiSelect => $this->selectedOptions->modelKeys(),
        };
    }
}
