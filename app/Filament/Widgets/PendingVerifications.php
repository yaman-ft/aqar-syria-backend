<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\VerificationRequestResource;
use App\Models\VerificationRequest;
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
            ])->defaultSort('id', 'desc')->paginated([5])
            ->recordUrl(fn (VerificationRequest $record) => VerificationRequestResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('No verification requests'));
    }
}
