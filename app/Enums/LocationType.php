<?php

namespace App\Enums;

enum LocationType: string
{
    case Country = 'country';
    case Governorate = 'governorate';
    case City = 'city';
    case District = 'district';
}
