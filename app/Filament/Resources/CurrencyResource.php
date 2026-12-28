<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListCurrency;
use App\Filament\Pages\ViewCurrency;
use App\Models\Currency;

class CurrencyResource extends CatalogResource
{
    protected static ?string $model = Currency::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'code', 'name_ar', 'name_en', 'symbol', 'decimal_places', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    public static function getPages(): array
    {
        return ['index' => ListCurrency::route('/'), 'view' => ViewCurrency::route('/{record}')];
    }
}
