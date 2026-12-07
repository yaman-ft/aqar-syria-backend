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

    public function hasOptions(): bool
    {
        return $this === self::SingleSelect || $this === self::MultiSelect;
    }
}
