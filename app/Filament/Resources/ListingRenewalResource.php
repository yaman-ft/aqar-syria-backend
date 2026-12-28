<?php

namespace App\Filament\Resources;

use App\Actions\ManageListing;
use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListListingRenewal;
use App\Filament\Pages\ViewListingRenewal;
use App\Models\ListingRenewal;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Table;

class ListingRenewalResource extends AdminResource
{
    protected static ?string $model = ListingRenewal::class;

    protected static Permission $permission = Permission::AccessPlatformAdmin;

    protected static array $columns = ['id', 'listing_id', 'requested_by', 'status', 'previous_expires_at', 'requested_at'];

    protected static array $details = ['reviewed_by', 'reviewed_at', 'new_expires_at', 'reason'];

    protected static array $searchable = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Marketplace';

    public static function getPages(): array
    {
        return ['index' => ListListingRenewal::route('/'), 'view' => ViewListingRenewal::route('/{record}')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([static::enumFilter('status', ['pending', 'approved', 'rejected', 'cancelled'])]);
    }

    protected static function relatedDetails(): array
    {
        return [
            TextEntry::make('listing.title')->label(__('Listing'))
                ->visible(fn (ListingRenewal $record) => $record->listing && ListingResource::canView($record->listing))
                ->url(fn (ListingRenewal $record) => ListingResource::getUrl('view', ['record' => $record->listing])),
        ];
    }

    protected static function decisions(): array
    {
        return array_map(fn (string $name) => static::decision($name, fn (ListingRenewal $record) => $record->status === 'pending',
            fn (User $actor, ListingRenewal $record, string $reason) => app(ManageListing::class)->moderateRenewal($actor, $record, $name === 'approve', $reason)), ['approve', 'reject']);
    }
}
