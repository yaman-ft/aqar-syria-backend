<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListPropertyType;
use App\Filament\Pages\ViewPropertyType;
use App\Models\PropertyType;
use Filament\Infolists\Components\RepeatableEntry;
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
            RepeatableEntry::make('attribute_definitions')->label(__('admin.records.attribute_definitions'))
                ->state(fn (PropertyType $record) => $record->attributes()->orderByPivot('sort_order')->orderBy('attributes.id')
                    ->get()->map(fn ($attribute) => [
                        'label' => static::catalogLabel($attribute),
                        'type' => static::enumLabel($attribute->data_type->value),
                        'required' => static::displayState('is_required', (bool) $attribute->pivot->is_required),
                        'filterable' => static::displayState('is_filterable', (bool) $attribute->pivot->is_filterable),
                        'minimum' => $attribute->pivot->min_value,
                        'maximum' => $attribute->pivot->max_value,
                    ])->all())
                ->grid(['md' => 2, 'xl' => 3])->schema([
                    TextEntry::make('label')->hiddenLabel()->weight('semibold'),
                    TextEntry::make('type')->label(__('admin.records.data_type')),
                    TextEntry::make('required')->label(__('admin.records.required')),
                    TextEntry::make('filterable')->label(__('admin.records.filterable')),
                    TextEntry::make('minimum')->label(__('admin.records.minimum'))->placeholder('—'),
                    TextEntry::make('maximum')->label(__('admin.records.maximum'))->placeholder('—'),
                ]),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListPropertyType::route('/'), 'view' => ViewPropertyType::route('/{record}')];
    }
}
