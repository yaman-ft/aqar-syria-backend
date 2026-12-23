<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OrganizationResource;
use Filament\Resources\Pages\ListRecords;

class ListOrganization extends ListRecords
{
    protected static string $resource = OrganizationResource::class;
}
