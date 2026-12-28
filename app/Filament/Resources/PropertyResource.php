<?php

namespace App\Filament\Resources;

use App\Enums\AttributeDataType;
use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListProperty;
use App\Filament\Pages\ViewProperty;
use App\Models\Property;
use App\Models\PropertyAttributeValue;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class PropertyResource extends AdminResource
{
    protected static ?string $model = Property::class;

    protected static Permission $permission = Permission::ViewPlatformProperties;

    protected static array $columns = ['id', 'propertyType.name_en', 'owner_user_id', 'organization_id', 'location_id', 'total_area', 'availability_status'];

    protected static array $details = ['net_area', 'created_at', 'updated_at'];

    protected static array $searchable = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Marketplace';

    protected static function relatedDetails(): array
    {
        return [
            RepeatableEntry::make('specifications')->label(__('admin.records.specifications'))
                ->state(fn (Property $record) => static::specifications($record))
                ->grid(['md' => 2, 'xl' => 3])->placeholder(__('admin.records.no_specifications'))
                ->schema([
                    TextEntry::make('label')->hiddenLabel()->weight('semibold'),
                    TextEntry::make('value')->hiddenLabel()->badge(fn ($state): bool => is_array($state))
                        ->placeholder(__('admin.values.unavailable')),
                ]),
            TextEntry::make('amenities')->label(__('Amenities'))
                ->state(fn (Property $record) => $record->amenities()->orderBy('amenities.id')->limit(50)->get()
                    ->map(fn (Model $amenity) => static::catalogLabel($amenity))->all())->badge(),
            RepeatableEntry::make('listings')->label(__('Listings'))
                ->visible(fn () => ListingResource::canViewAny())
                ->state(fn (Property $record) => $record->listings()->latest('id')->limit(20)->get()
                    ->filter(fn ($listing) => ListingResource::canView($listing))
                    ->map(fn ($listing) => [
                        'title' => $listing->title,
                        'status' => static::enumLabel($listing->publication_status->value),
                        'url' => ListingResource::getUrl('view', ['record' => $listing]),
                    ])->values()->all())
                ->schema([
                    TextEntry::make('title')->label(__('Listing'))->url(fn ($state, $get) => $get('url')),
                    TextEntry::make('status')->label(__('Status'))->badge(),
                ]),
            RepeatableEntry::make('verification_requests')->label(__('Verification Requests'))
                ->visible(fn () => VerificationRequestResource::canViewAny())
                ->state(fn (Property $record) => VerificationRequestResource::getEloquentQuery()
                    ->where('property_id', $record->getKey())->latest('id')->limit(10)->get(['id', 'status'])
                    ->filter(fn ($request) => VerificationRequestResource::canView($request))
                    ->map(fn ($request) => ['id' => $request->id, 'status' => static::enumLabel($request->status)])
                    ->values()->all())
                ->schema([
                    TextEntry::make('id')->label(__('Request ID'))
                        ->url(fn ($state) => VerificationRequestResource::getUrl('view', ['record' => $state])),
                    TextEntry::make('status')->label(__('Status'))->badge(),
                ]),
        ];
    }

    private static function specifications(Property $record): array
    {
        return $record->attributeValues()
            ->reorder()
            ->leftJoin('property_type_attributes as definition_order', function ($join): void {
                $join->on('definition_order.property_type_id', '=', 'property_attributes.property_type_id')
                    ->on('definition_order.attribute_id', '=', 'property_attributes.attribute_id');
            })
            ->select('property_attributes.*')
            ->orderByRaw('CASE WHEN definition_order.sort_order IS NULL THEN 1 ELSE 0 END')
            ->orderBy('definition_order.sort_order')->orderBy('property_attributes.attribute_id')
            ->with(['definition', 'selectedOption', 'selectedOptions' => fn ($query) => $query
                ->orderBy('attribute_options.sort_order')->orderBy('attribute_options.id')])
            ->get()->map(fn (PropertyAttributeValue $attribute) => [
                'label' => $attribute->definition ? static::catalogLabel($attribute->definition) : __('admin.records.specification'),
                'value' => static::specificationValue($attribute),
            ])->all();
    }

    private static function specificationValue(PropertyAttributeValue $attribute): mixed
    {
        $value = $attribute->value();
        if ($value === null) {
            return null;
        }

        return match ($attribute->data_type) {
            AttributeDataType::Boolean => static::displayState('value_boolean', $value),
            AttributeDataType::Integer, AttributeDataType::Decimal => trim($value.' '.match ($attribute->definition?->unit) {
                'm' => __('Meters'),
                null => '',
                default => $attribute->definition->unit,
            }),
            AttributeDataType::Date => Carbon::parse($value)->locale(app()->getLocale())->isoFormat('LL'),
            AttributeDataType::SingleSelect => $attribute->selectedOption ? static::catalogLabel($attribute->selectedOption) : null,
            AttributeDataType::MultiSelect => $attribute->selectedOptions->map(fn (Model $option) => static::catalogLabel($option))->all(),
            AttributeDataType::Text => $value,
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListProperty::route('/'), 'view' => ViewProperty::route('/{record}')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([static::enumFilter('availability_status', ['available', 'reserved', 'sold', 'rented', 'unavailable'])]);
    }
}
