<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListProperty;
use App\Models\Property;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PropertyResource extends AdminResource
{
    protected static ?string $model = Property::class;

    protected static Permission $permission = Permission::ViewPlatformProperties;

    protected static array $columns = ['id', 'propertyType.name_en', 'owner_user_id', 'organization_id', 'location_id', 'total_area', 'availability_status'];

    protected static array $details = ['net_area'];

    protected static array $searchable = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Marketplace';

    protected static function relatedDetails(): array
    {
        return [
            TextEntry::make('attributes')->state(fn (Property $record) => $record->attributeValues()->with('selectedOptions')->limit(50)->get()->map(fn ($attribute) => "#$attribute->attribute_id ? {$attribute->data_type->value} ? ".json_encode($attribute->value(), JSON_UNESCAPED_UNICODE)
            )->all())->listWithLineBreaks(),
            TextEntry::make('amenities')->state(fn (Property $record) => $record->amenities()->limit(50)->pluck('amenities.name_en')->all())->listWithLineBreaks(),
            TextEntry::make('listings')->state(fn (Property $record) => $record->listings()->latest('id')->limit(20)->get()->map(fn ($listing) => "#$listing->id ? {$listing->publication_status->value} ? $listing->title")->all())->listWithLineBreaks(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListProperty::route('/')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([SelectFilter::make('availability_status')->options(array_combine(['available', 'reserved', 'sold', 'rented', 'unavailable'], ['available', 'reserved', 'sold', 'rented', 'unavailable']))]);
    }
}
