<?php

namespace App\Enums;

enum PreferenceOperator: string
{
    case Eq = 'eq';
    case Gte = 'gte';
    case Lte = 'lte';
    case Between = 'between';
    case In = 'in';
}
