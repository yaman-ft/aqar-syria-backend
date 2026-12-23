<?php

namespace App\Filament\Pages;

use App\Filament\Resources\VerificationRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListVerificationRequest extends ListRecords
{
    protected static string $resource = VerificationRequestResource::class;
}
