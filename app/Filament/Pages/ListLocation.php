<?php

namespace App\Filament\Pages;

use App\Filament\Resources\LocationResource;
use Filament\Resources\Pages\ListRecords;

class ListLocation extends ListRecords
{
    protected static string $resource = LocationResource::class;
}
