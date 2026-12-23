<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CurrencyResource;
use Filament\Resources\Pages\ListRecords;

class ListCurrency extends ListRecords
{
    protected static string $resource = CurrencyResource::class;
}
