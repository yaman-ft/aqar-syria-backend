<?php

namespace App\Filament\Pages;

use App\Filament\Resources\AttributeOptionResource;
use Filament\Resources\Pages\ListRecords;

class ListAttributeOption extends ListRecords
{
    protected static string $resource = AttributeOptionResource::class;
}
