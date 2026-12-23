<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\ListRecords;

class ListUser extends ListRecords
{
    protected static string $resource = UserResource::class;
}
