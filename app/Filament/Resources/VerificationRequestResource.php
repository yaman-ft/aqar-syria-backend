<?php

namespace App\Filament\Resources;

use App\Actions\ManageVerification;
use App\Enums\AuthorizationPermission as Permission;
use App\Filament\Pages\ListVerificationRequest;
use App\Filament\Pages\ViewVerificationRequest;
use App\Models\User;
use App\Models\VerificationRequest;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class VerificationRequestResource extends AdminResource
{
    protected static ?string $model = VerificationRequest::class;

    protected static Permission $permission = Permission::ReviewVerifications;

    protected static string|\UnitEnum|null $navigationGroup = 'Accounts';

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $attributes = request()->attributes;
        if (! $attributes->has('admin.pending-verifications')) {
            $attributes->set('admin.pending-verifications', static::getEloquentQuery()->pending()->count());
        }

        return (string) $attributes->get('admin.pending-verifications');
    }

    public static function pendingUrl(): string
    {
        return static::getUrl(parameters: ['filters' => ['status' => ['value' => 'pending_review']]]);
    }

    public static function statusOptions(): array
    {
        return [
            'pending_review' => __('Pending review'),
            'verified' => __('Verified'),
            'rejected' => __('Rejected'),
            'revoked' => __('Revoked'),
        ];
    }

    protected static function relatedDetails(): array
    {
        return [
            RepeatableEntry::make('attachments')->label(__('Verification documents'))->state(fn (VerificationRequest $record) => $record->documents()->get(['id', 'mime', 'size'])->map(fn ($file) => [
                'mime' => $file->mime, 'size' => $file->size,
                'download' => route('panel.verification-document', [$record->id, $file->id]),
            ])->all())->schema([
                TextEntry::make('mime')->label(__('File type')),
                TextEntry::make('size')->label(__('Size (bytes)')),
                TextEntry::make('download')->hiddenLabel()->formatStateUsing(fn () => __('Download attachment'))
                    ->url(fn (string $state) => $state),
            ]),
            static::trustHistory('verification'),
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Submission'))->columns(2)->columnSpanFull()->schema([
                TextEntry::make('id')->label(__('Request ID')),
                TextEntry::make('verification_type')->label(__('Verification type'))
                    ->state(fn (VerificationRequest $record) => __(ucfirst($record->verificationType()))),
                TextEntry::make('submitter.name')->label(__('Applicant')),
                TextEntry::make('created_at')->label(__('Submitted at'))->dateTime(),
                TextEntry::make(app()->isLocale('ar') ? 'organization.name_ar' : 'organization.name_en')
                    ->label(__('Organization'))->visible(fn (VerificationRequest $record) => $record->organization_id !== null),
                TextEntry::make('property_id')->label(__('Property'))->visible(fn (VerificationRequest $record) => $record->property_id !== null),
            ]),
            Section::make(__('Review decision'))->columns(2)->columnSpanFull()->schema([
                TextEntry::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state) => static::statusOptions()[$state]),
                TextEntry::make('reviewer.name')->label(__('Reviewer'))->placeholder('—'),
                TextEntry::make('reviewed_at')->label(__('Reviewed at'))->dateTime()->placeholder('—'),
                TextEntry::make('reason')->label(__('Reason'))->placeholder('—'),
            ]),
            Section::make(__('Verification documents and history'))->columnSpanFull()->schema(static::relatedDetails()),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListVerificationRequest::route('/'), 'view' => ViewVerificationRequest::route('/{record}')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('id')->label(__('Request ID'))->searchable(query: fn (Builder $query, string $search) => ctype_digit($search) && strlen($search) <= 18 ? $query->whereKey($search) : $query->whereRaw('1 = 0'))->sortable(),
            TextColumn::make('submitter.name')->label(__('Applicant'))->searchable(['name', 'first_name', 'last_name']),
            TextColumn::make('verification_type')->label(__('Verification type'))->state(fn (VerificationRequest $record) => __(ucfirst($record->verificationType()))),
            TextColumn::make(app()->isLocale('ar') ? 'organization.name_ar' : 'organization.name_en')->label(__('Organization'))->placeholder('—'),
            TextColumn::make('property_id')->label(__('Property'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn (string $state) => static::statusOptions()[$state]),
            TextColumn::make('created_at')->label(__('Submitted at'))->dateTime()->sortable(),
            TextColumn::make('reviewer.name')->label(__('Reviewer'))->placeholder('—')->toggleable(),
            TextColumn::make('reviewed_at')->label(__('Reviewed at'))->dateTime()->toggleable(),
            TextColumn::make('reason')->label(__('Reason'))->limit(70)->toggleable(isToggledHiddenByDefault: true),
        ])->filters([SelectFilter::make('subject')->label(__('Verification type'))->options(['user_id' => __('Identity'), 'organization_id' => __('Organization'), 'property_id' => __('Property')])
            ->query(function (Builder $query, array $data) {
                $subject = $data['value'] ?? null;

                return in_array($subject, ['user_id', 'organization_id', 'property_id'], true) ? $query->whereNotNull($subject) : $query;
            }),
            SelectFilter::make('status')->label(__('Status'))->options(static::statusOptions())->default('pending_review'),
            SelectFilter::make('submitter')->label(__('Applicant'))->relationship('submitter', 'first_name')->searchable(['first_name', 'last_name'])
                ->getOptionLabelFromRecordUsing(fn (User $record) => $record->name),
            SelectFilter::make('reviewer')->label(__('Reviewer'))->relationship('reviewer', 'first_name')->searchable(['first_name', 'last_name'])
                ->getOptionLabelFromRecordUsing(fn (User $record) => $record->name),
            Filter::make('submitted')->label(__('Submitted at'))->schema([
                DatePicker::make('from')->label(__('From')),
                DatePicker::make('until')->label(__('Until'))->afterOrEqual('from'),
            ])->query(function (Builder $query, array $data): Builder {
                $dates = Validator::make($data, [
                    'from' => ['nullable', 'date_format:Y-m-d'],
                    'until' => ['nullable', 'date_format:Y-m-d'],
                ])->validate();

                return $query
                    ->when($dates['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', $date))
                    ->when($dates['until'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<', Carbon::parse($date, 'UTC')->addDay()));
            }),
        ])->emptyStateHeading(__('No verification requests'))
            ->recordUrl(fn (VerificationRequest $record) => static::getUrl('view', ['record' => $record]));
    }

    public static function decisions(): array
    {
        return array_map(fn (string $name) => static::decision($name,
            fn (VerificationRequest $record) => $record->status === ($name === 'revoke' ? 'verified' : 'pending_review'),
            function (User $actor, VerificationRequest $record, ?string $reason) use ($name): void {
                app(ManageVerification::class)->review($actor, $record->id, $name, $reason);
                request()->attributes->remove('admin.pending-verifications');
            },
            1000, $name !== 'approve')->label(__(ucfirst($name).' verification request'))
            ->modalHeading(__(ucfirst($name).' verification request'))
            ->modalSubmitActionLabel(__(ucfirst($name)))
            ->modalDescription(__('Confirm this verification decision.'))
            ->after(fn ($livewire) => $livewire->dispatch('refresh-sidebar'))
            ->schema($name === 'approve' ? [] : [
                Textarea::make('reason')->label(__('Reason'))->required()->minLength(3)->maxLength(1000)
                    ->mutateStateForValidationUsing(fn (?string $state) => trim((string) $state))
                    ->rules(['not_regex:/\x00/']),
            ]), ['approve', 'reject', 'revoke']);
    }
}
