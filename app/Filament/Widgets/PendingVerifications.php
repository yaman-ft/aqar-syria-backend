<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\VerificationRequestResource;
use App\Models\VerificationRequest;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class PendingVerifications extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return VerificationRequestResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table->heading(__('Recent pending verification requests'))
            ->query(fn () => VerificationRequestResource::getEloquentQuery()->pending()
                ->select('id', 'user_id', 'organization_id', 'property_id', 'created_at'))
            ->columns([
                TextColumn::make('id')->label(__('Request ID')),
                TextColumn::make('verification_type')->label(__('Verification type'))
                    ->state(fn (VerificationRequest $record) => __(ucfirst($record->verificationType()))),
                TextColumn::make('created_at')->label(__('Submitted at'))->dateTime(),
                TextColumn::make('waiting')->label(__('admin.dashboard.waiting'))
                    ->state(fn (VerificationRequest $record) => $record->created_at)->since(),
            ])->defaultSort('id', 'desc')->paginated([5])
            ->recordActions([
                Action::make('review')->label(__('admin.dashboard.review'))->icon('heroicon-o-clipboard-document-check')
                    ->authorize(fn (VerificationRequest $record) => VerificationRequestResource::canView($record))
                    ->url(fn (VerificationRequest $record) => VerificationRequestResource::getUrl('view', ['record' => $record])),
            ])
            ->recordUrl(fn (VerificationRequest $record) => VerificationRequestResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('No verification requests'));
    }
}
