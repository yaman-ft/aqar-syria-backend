<?php

namespace App\Filament\Resources;

use App\Actions\ManageListing;
use App\Actions\ManageListingReport;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\ListingStatus;
use App\Filament\Pages\ListListingReport;
use App\Models\Listing;
use App\Models\ListingReport;
use App\Models\User;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ListingReportResource extends AdminResource
{
    protected static ?string $model = ListingReport::class;

    protected static Permission $permission = Permission::ReviewListingReports;

    protected static array $columns = ['id', 'listing_id', 'reason', 'status', 'created_at'];

    protected static array $details = ['reporter_id', 'reviewer_id', 'description', 'decision_reason', 'reviewed_at'];

    protected static array $searchable = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Moderation';

    protected static function relatedDetails(): array
    {
        return [static::trustHistory('report')];
    }

    public static function getPages(): array
    {
        return ['index' => ListListingReport::route('/')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([SelectFilter::make('status')->options(array_combine(['open', 'under_review', 'resolved', 'dismissed'], ['open', 'under_review', 'resolved', 'dismissed'])),
            SelectFilter::make('reason')->options(array_combine(['fraud', 'misleading_information', 'duplicate_listing', 'inappropriate_content', 'incorrect_price', 'unavailable_property', 'other'], ['fraud', 'misleading_information', 'duplicate_listing', 'inappropriate_content', 'incorrect_price', 'unavailable_property', 'other']))]);
    }

    protected static function decisions(): array
    {
        $actions = array_map(fn (string $name) => static::decision($name,
            fn (ListingReport $record) => $record->status === 'open' || ($record->status === 'under_review' && $name !== 'under_review'),
            fn (User $actor, ListingReport $record, string $reason) => app(ManageListingReport::class)->review($actor, $record->id, $name, $reason),
            1000), ['under_review', 'resolved', 'dismissed']);

        $actions[] = static::decision('suspend_listing',
            fn (ListingReport $report) => ListingResource::canViewAny()
                && Listing::query()->publiclyVisible()->whereKey($report->listing_id)->exists(),
            function (User $actor, ListingReport $report, string $reason): void {
                abort_unless(ListingResource::canViewAny(), 403);
                app(ManageListing::class)->moderate($actor,
                    Listing::findOrFail($report->listing_id), ListingStatus::Suspended, $reason);
            });

        return $actions;
    }
}
