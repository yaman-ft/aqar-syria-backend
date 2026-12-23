<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ListingResource;
use Filament\Pages\Dashboard;

class AdminDashboard extends Dashboard
{
    public static function canAccess(): bool
    {
        return ListingResource::canViewAny();
    }
}
