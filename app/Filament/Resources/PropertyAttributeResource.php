<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListPropertyAttribute;
use App\Filament\Pages\ViewPropertyAttribute;
use App\Models\PropertyAttribute;

class PropertyAttributeResource extends CatalogResource
{
    protected static ?string $model = PropertyAttribute::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'code', 'name_ar', 'name_en', 'data_type', 'unit', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    public static function getPages(): array
    {
        return ['index' => ListPropertyAttribute::route('/'), 'view' => ViewPropertyAttribute::route('/{record}')];
    }
}
