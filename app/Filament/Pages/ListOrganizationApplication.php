<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OrganizationApplicationResource;
use Filament\Resources\Pages\ListRecords;

class ListOrganizationApplication extends ListRecords
{
    protected static string $resource = OrganizationApplicationResource::class;
}
