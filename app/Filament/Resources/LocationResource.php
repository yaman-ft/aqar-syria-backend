<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListLocation;
use App\Filament\Pages\ViewLocation;
use App\Models\Location;

class LocationResource extends CatalogResource
{
    protected static ?string $model = Location::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'code', 'name_ar', 'name_en', 'country_id', 'parent_id', 'location_type', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    public static function getPages(): array
    {
        return ['index' => ListLocation::route('/'), 'view' => ViewLocation::route('/{record}')];
    }
}
