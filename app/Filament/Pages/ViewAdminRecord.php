<?php

namespace App\Filament\Pages;

use Filament\Resources\Pages\ViewRecord;

abstract class ViewAdminRecord extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return static::getResource()::detailActions();
    }
}
