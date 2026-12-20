<?php

namespace App\Enums;

enum AttributeDataType: string
{
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Text = 'text';
    case Date = 'date';
    case SingleSelect = 'single_select';
    case MultiSelect = 'multi_select';

    public function scalarRules(): array
    {
        return match ($this) {
            self::Integer => ['required', 'integer:strict'],
            self::Decimal => ['required', 'numeric', 'decimal:0,3', 'between:-999999999999.999,999999999999.999'],
            self::Boolean => ['required', 'boolean:strict'],
            self::Text => ['required', 'string', 'max:4000', 'not_regex:/\x00/'],
            self::Date => ['required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            default => throw new \LogicException('Option attributes use catalog option identifiers.'),
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::SingleSelect || $this === self::MultiSelect;
    }
}
