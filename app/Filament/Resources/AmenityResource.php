<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListAmenity;
use App\Filament\Pages\ViewAmenity;
use App\Models\Amenity;

class AmenityResource extends CatalogResource
{
    protected static ?string $model = Amenity::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'code', 'name_ar', 'name_en', 'category', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    public static function getPages(): array
    {
        return ['index' => ListAmenity::route('/'), 'view' => ViewAmenity::route('/{record}')];
    }
}
