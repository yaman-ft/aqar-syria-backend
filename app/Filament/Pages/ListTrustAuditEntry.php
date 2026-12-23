<?php

namespace App\Filament\Pages;

use App\Filament\Resources\TrustAuditEntryResource;
use Filament\Resources\Pages\ListRecords;

class ListTrustAuditEntry extends ListRecords
{
    protected static string $resource = TrustAuditEntryResource::class;
}
