<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ListingRenewalResource;
use App\Filament\Resources\ListingReportResource;
use App\Filament\Resources\ListingResource;
use App\Filament\Resources\OrganizationApplicationResource;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

class ModerationQueue extends TableWidget
{
    protected static ?int $sort = 2;

    #[Locked]
    public string $queue;

    public const QUEUES = [
        'listing' => [ListingResource::class, 'title', 'submitted_at', 'publication_status', ['pending_review']],
        'renewal' => [ListingRenewalResource::class, 'listing_id', 'requested_at', 'status', ['pending']],
        'application' => [OrganizationApplicationResource::class, 'id', 'application_submitted_at', 'status', ['pending']],
        'report' => [ListingReportResource::class, 'listing_id', 'created_at', 'status', ['open', 'under_review']],
    ];

    public function table(Table $table): Table
    {
        [$resource, $subject, $submitted, $status, $states] = self::QUEUES[$this->queue];

        return $table->heading(__('admin.dashboard.'.$this->queue.'_queue'))
            ->query(fn () => $resource::getEloquentQuery()->whereIn($status, $states))
            ->columns([
                TextColumn::make('id')->label(__('ID')),
                ...($subject === 'id' ? [] : [TextColumn::make($subject)->label($subject === 'title' ? __('Listing') : __('Listing ID'))->limit(40)]),
                TextColumn::make($submitted)->label(__('Submitted at'))->dateTime(),
                TextColumn::make('waiting')->label(__('admin.dashboard.waiting'))
                    ->state(fn (Model $record) => $record->{$submitted}
                        ? Carbon::parse($record->{$submitted})->locale(app()->getLocale())->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE)
                        : null),
                TextColumn::make($status)->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => __('admin.values.'.($state instanceof \BackedEnum ? $state->value : $state))),
            ])
            ->defaultSort($submitted, 'asc')->paginated([5])->queryStringIdentifier($this->queue)
            ->emptyStateHeading(__('admin.dashboard.empty_queue'))
            ->recordUrl(fn (Model $record) => $resource::canView($record) ? $resource::getUrl('view', ['record' => $record]) : null)
            ->recordActions([
                Action::make('review')->label(__('admin.dashboard.review'))->icon('heroicon-o-clipboard-document-check')
                    ->authorize(fn (Model $record) => $resource::canView($record))
                    ->url(fn (Model $record) => $resource::getUrl('view', ['record' => $record])),
            ]);
    }
}
