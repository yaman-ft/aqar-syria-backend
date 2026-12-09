<?php

namespace App\Enums;

enum PropertyAvailability: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Rented = 'rented';
    case Unavailable = 'unavailable';
}
