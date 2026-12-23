<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PropertyTypeResource;
use Filament\Resources\Pages\ListRecords;

class ListPropertyType extends ListRecords
{
    protected static string $resource = PropertyTypeResource::class;
}
