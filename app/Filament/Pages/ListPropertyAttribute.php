<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PropertyAttributeResource;
use Filament\Resources\Pages\ListRecords;

class ListPropertyAttribute extends ListRecords
{
    protected static string $resource = PropertyAttributeResource::class;
}
