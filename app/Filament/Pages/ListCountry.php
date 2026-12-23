<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CountryResource;
use Filament\Resources\Pages\ListRecords;

class ListCountry extends ListRecords
{
    protected static string $resource = CountryResource::class;
}
