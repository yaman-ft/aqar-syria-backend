<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PropertyResource;
use Filament\Resources\Pages\ListRecords;

class ListProperty extends ListRecords
{
    protected static string $resource = PropertyResource::class;
}
