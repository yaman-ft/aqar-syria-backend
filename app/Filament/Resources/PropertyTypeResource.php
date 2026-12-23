<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListPropertyType;
use App\Models\PropertyType;
use Filament\Infolists\Components\TextEntry;

class PropertyTypeResource extends CatalogResource
{
    protected static ?string $model = PropertyType::class;

    protected static Permission $permission = Permission::ManageReferenceCatalog;

    protected static array $columns = ['id', 'code', 'name_ar', 'name_en', 'is_active'];

    protected static array $details = [];

    protected static array $searchable = ['code', 'name_ar', 'name_en'];

    protected static string|\UnitEnum|null $navigationGroup = 'Reference Data';

    protected static function relatedDetails(): array
    {
        return [
            TextEntry::make('attribute_definitions')->state(fn (PropertyType $record) => $record->attributes()->limit(100)->get()->map(fn ($attribute) => "$attribute->name_en ? {$attribute->data_type->value} ? ".json_encode($attribute->pivot->only([
                'is_required', 'is_filterable', 'min_value', 'max_value',
            ]))
            )->all())->listWithLineBreaks(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListPropertyType::route('/')];
    }
}
