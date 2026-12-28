<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListAttributeOption;
use App\Filament\Pages\ViewAttributeOption;
use App\Models\AttributeOption;

class AttributeOptionResource extends CatalogResource
{
    protected static ?string $model = AttributeOption::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'attribute_id', 'code', 'name_ar', 'name_en', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    public static function getPages(): array
    {
        return ['index' => ListAttributeOption::route('/'), 'view' => ViewAttributeOption::route('/{record}')];
    }
}
