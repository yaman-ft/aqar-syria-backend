<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListCountry;
use App\Filament\Pages\ViewCountry;
use App\Models\Country;

class CountryResource extends CatalogResource
{
    protected static ?string $model = Country::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'code', 'name_ar', 'name_en', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    public static function getPages(): array
    {
        return ['index' => ListCountry::route('/'), 'view' => ViewCountry::route('/{record}')];
    }
}
