<?php

namespace App\Enums;

enum PreferenceImportance: string
{
    case Required = 'required';
    case Preferred = 'preferred';
    case Optional = 'optional';
}
