<?php

namespace App\Filament\Resources;

use App\Actions\ManageVerification;
use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListVerificationRequest;
use App\Models\User;
use App\Models\VerificationRequest;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VerificationRequestResource extends AdminResource
{
    protected static ?string $model = VerificationRequest::class;

    protected static Permission $permission = Permission::ReviewVerifications;

    protected static array $columns = ['id', 'submitter_id', 'user_id', 'organization_id', 'property_id', 'status', 'created_at'];

    protected static array $details = ['reviewer_id', 'reviewed_at', 'reason'];

    protected static array $searchable = [];

    protected static string|\UnitEnum|null $navigationGroup = 'Moderation';

    protected static function relatedDetails(): array
    {
        return [
            RepeatableEntry::make('attachments')->state(fn (VerificationRequest $record) => $record->documents()->get(['id', 'mime', 'size'])->map(fn ($file) => [
                'mime' => $file->mime, 'size' => $file->size,
                'download' => route('panel.verification-document', [$record->id, $file->id]),
            ])->all())->schema([
                TextEntry::make('mime'),
                TextEntry::make('size'),
                TextEntry::make('download')->formatStateUsing(fn () => __('Download attachment'))
                    ->url(fn (string $state) => $state),
            ]),
            static::trustHistory('verification'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListVerificationRequest::route('/')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([SelectFilter::make('subject')->options(['user_id' => 'Identity', 'organization_id' => 'Organization', 'property_id' => 'Property'])
            ->query(function (Builder $query, array $data) {
                $subject = $data['value'] ?? null;

                return in_array($subject, ['user_id', 'organization_id', 'property_id'], true) ? $query->whereNotNull($subject) : $query;
            }),
            SelectFilter::make('status')->options(array_combine(['pending_review', 'verified', 'rejected', 'revoked'], ['pending_review', 'verified', 'rejected', 'revoked']))]);
    }

    protected static function decisions(): array
    {
        return array_map(fn (string $name) => static::decision($name,
            fn (VerificationRequest $record) => $record->status === ($name === 'revoke' ? 'verified' : 'pending_review'),
            fn (User $actor, VerificationRequest $record, ?string $reason) => app(ManageVerification::class)->review($actor, $record->id, $name, $reason),
            1000, $name !== 'approve'), ['approve', 'reject', 'revoke']);
    }
}
