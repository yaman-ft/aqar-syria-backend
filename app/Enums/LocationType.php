<?php

namespace App\Enums;

enum LocationType: string
{
    case Country = 'country';
    case Governorate = 'governorate';
    case City = 'city';
    case District = 'district';
    case Subdistrict = 'subdistrict';
    case Town = 'town';
    case Village = 'village';
    case Neighborhood = 'neighborhood';
    case Locality = 'locality';
}
