<?php

namespace App\Filament\Resources;

use App\Actions\ManageListing;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\ListingStatus;
use App\Filament\Pages\ListListing;
use App\Models\Listing;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ListingResource extends AdminResource
{
    protected static ?string $model = Listing::class;

    protected static Permission $permission = Permission::AccessPlatformAdmin;

    protected static array $columns = ['id', 'title', 'purpose', 'publication_status', 'price', 'currency_id', 'published_at', 'expires_at'];

    protected static array $details = ['slug', 'description', 'rental_period', 'organization_id', 'property_id', 'approved_at', 'renewal_count'];

    protected static array $searchable = ['title', 'slug'];

    protected static string|\UnitEnum|null $navigationGroup = 'Moderation';

    protected static function relatedDetails(): array
    {
        return [
            RepeatableEntry::make('review_snapshot')->state(fn (Listing $record) => $record->reviewedImages()->get(['media.id'])->map(fn ($image) => [
                'url' => route('panel.listing-media', [$record->id, $image->id, 'thumbnail']),
            ])->all())->schema([ImageEntry::make('url')->label(__('Reviewed image'))]),
            ...array_map(fn (string $table, string $label) => TextEntry::make($label)->state(fn (Listing $record) => DB::table($table)->where('listing_id', $record->id)->latest('id')->limit(20)->get()
                ->map(fn ($row) => match ($table) {
                    'listing_reviews' => "$row->reviewed_at ? $row->decision ? $row->reason",
                    'listing_status_history' => "$row->changed_at ? $row->old_status ? $row->new_status",
                    default => "$row->changed_at ? $row->old_price ? $row->new_price",
                })->all())->listWithLineBreaks(),
                ['listing_reviews', 'listing_status_history', 'listing_price_history'],
                ['moderation_history', 'status_history', 'price_history'],
            ),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListListing::route('/')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([SelectFilter::make('currency_id')->relationship('currency', 'code'),
            SelectFilter::make('organization_id')->relationship('organization', 'name_ar')->searchable(),
            Filter::make('property_reference')->schema([
                TextInput::make('type')->label(__('Property type ID'))->integer(),
                TextInput::make('location')->label(__('Location UUID'))->maxLength(36),
            ])->query(function (Builder $query, array $data) {
                $validator = Validator::make($data, [
                    'type' => ['nullable', 'integer', 'between:1,999999999999999999'],
                    'location' => ['nullable', 'uuid'],
                ]);
                if ($validator->fails()) {
                    return $query->whereRaw('1 = 0');
                }
                $safe = $validator->validated();

                return $query->when($safe['type'] ?? null, fn ($query, $id) => $query->whereRelation('property', 'property_type_id', $id))
                    ->when($safe['location'] ?? null, fn ($query, $id) => $query->whereRelation('property', 'location_id', $id));
            }),
            SelectFilter::make('purpose')->options(array_combine(['sale', 'rent'], ['sale', 'rent'])),
            SelectFilter::make('publication_status')->options(array_combine(['draft', 'pending_review', 'published', 'rejected', 'suspended', 'expired', 'archived', 'closed'], ['draft', 'pending_review', 'published', 'rejected', 'suspended', 'expired', 'archived', 'closed']))]);
    }

    protected static function decisions(): array
    {
        $states = ListingStatus::class;

        return array_map(fn (array $decision) => static::decision(
            $decision[0], fn (Listing $record) => $record->publication_status === $decision[1],
            fn (User $actor, Listing $record, string $reason) => app(ManageListing::class)->moderate($actor, $record, $decision[2], $reason)
        ), [
            ['approve', $states::PendingReview, $states::Published],
            ['reject', $states::PendingReview, $states::Rejected],
            ['suspend', $states::Published, $states::Suspended],
        ]);
    }
}
