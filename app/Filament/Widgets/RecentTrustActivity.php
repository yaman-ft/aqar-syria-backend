<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ListingReportResource;
use App\Filament\Resources\TrustAuditEntryResource;
use App\Filament\Resources\VerificationRequestResource;
use App\Models\TrustAuditEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentTrustActivity extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return TrustAuditEntryResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table->heading(__('admin.dashboard.recent_activity'))
            ->query(fn () => TrustAuditEntryResource::getEloquentQuery()
                ->select('id', 'actor_id', 'subject_type', 'subject_id', 'to_status', 'created_at'))
            ->columns([
                TextColumn::make('event')->label(__('Status'))->state(fn (TrustAuditEntry $record) => match ($record->subject_type) {
                    'verification' => __('Verification').': '.__('admin.values.'.$record->to_status),
                    'report' => __('Report').': '.__('admin.values.'.$record->to_status),
                    default => __('Status'),
                }),
                TextColumn::make('subject_id')->label(__('Record ID'))->url(function (TrustAuditEntry $record): ?string {
                    $resource = match ($record->subject_type) {
                        'verification' => VerificationRequestResource::class,
                        'report' => ListingReportResource::class,
                        default => null,
                    };

                    return $resource && $resource::canViewAny() ? $resource::getUrl('view', ['record' => $record->subject_id]) : null;
                }),
                TextColumn::make('actor_id')->label(__('Actor ID')),
                TextColumn::make('created_at')->label(__('Created at'))->dateTime(),
            ])->defaultSort('id', 'desc')->paginated([5])->queryStringIdentifier('trustActivity');
    }
}
