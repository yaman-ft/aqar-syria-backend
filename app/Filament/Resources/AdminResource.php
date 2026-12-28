<?php

namespace App\Filament\Resources;

use App\Enums\AuthorizationPermission as Permission;
use App\Models\User;
use App\Policies\TrustPolicy;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

abstract class AdminResource extends Resource
{
    protected static Permission $permission = Permission::AccessPlatformAdmin;

    protected static array $columns = ['id'];

    protected static array $details = [];

    protected static array $searchable = [];

    public static function permitted(): bool
    {
        $user = auth('web')->user()?->fresh();

        return $user instanceof User && app(TrustPolicy::class)->platform($user, Permission::AccessAdminPanel)
            && app(TrustPolicy::class)->platform($user, static::$permission);
    }

    public static function canViewAny(): bool
    {
        return static::permitted();
    }

    public static function canView(Model $record): bool
    {
        return static::permitted();
    }

    public static function getViewAuthorizationResponse(Model $record): Response
    {
        // The panel uses the platform policy. Marketplace policies scope advertiser routes.
        return static::canView($record) ? Response::allow() : Response::deny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    protected static bool $isGloballySearchable = false;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        $group = parent::getNavigationGroup();

        return is_string($group) ? __($group) : $group;
    }

    public static function getNavigationIcon(): string|\BackedEnum|Htmlable|null
    {
        return parent::getNavigationIcon() ?? match (static::class) {
            UserResource::class => 'heroicon-o-users',
            PropertyResource::class => 'heroicon-o-home-modern',
            ListingResource::class => 'heroicon-o-megaphone',
            ListingRenewalResource::class => 'heroicon-o-arrow-path',
            ListingReportResource::class => 'heroicon-o-flag',
            VerificationRequestResource::class => 'heroicon-o-shield-check',
            OrganizationApplicationResource::class => 'heroicon-o-clipboard-document-list',
            OrganizationResource::class => 'heroicon-o-building-office',
            TrustAuditEntryResource::class => 'heroicon-o-clock',
            default => 'heroicon-o-rectangle-stack',
        };
    }

    public static function getModelLabel(): string
    {
        return __(str(class_basename(static::class))->beforeLast('Resource')->headline()->toString());
    }

    public static function getPluralModelLabel(): string
    {
        if (app()->isLocale('ar')) {
            $label = str(class_basename(static::class))->beforeLast('Resource')->headline()->plural()->toString();

            return __($label);
        }

        return parent::getPluralModelLabel();
    }

    public static function getEloquentQuery(): Builder
    {
        abort_unless(static::permitted(), 403);

        return parent::getEloquentQuery();
    }

    public static function table(Table $table): Table
    {
        return $table->columns(array_map(
            fn (string $field) => TextColumn::make($field)
                ->label(static::fieldLabel($field))
                ->searchable(in_array($field, static::$searchable, true))
                ->badge(str_ends_with($field, 'status'))
                ->color(fn (mixed $state): ?string => str_ends_with($field, 'status') ? static::statusColor($state) : null)
                ->formatStateUsing(fn (mixed $state, Model $record) => static::displayField($field, $state, $record))
                ->limit(80),
            static::$columns,
        ))->defaultSort('id', 'desc')->paginated([15, 30, 50])
            ->recordUrl(fn (Model $record): ?string => static::canView($record) ? static::getUrl('view', ['record' => $record]) : null)
            ->recordActions(array_map(
                fn (Action $action) => $action->tooltip(fn () => $action->getLabel())->iconButton(),
                [ViewAction::make()->icon('heroicon-o-eye')->color('gray')->authorize(fn (Model $record) => static::canView($record)), ...static::detailActions()],
            ));
    }

    public static function detailActions(): array
    {
        return array_map(function (Action $action): Action {
            [$icon, $color] = match ($action->getName()) {
                'editLabels' => ['pencil-square', 'primary'],
                'approve', 'activate', 'resolved' => ['check-circle', 'success'],
                'reject', 'revoke', 'dismissed' => ['x-circle', 'danger'],
                'suspend', 'suspend_listing' => ['pause-circle', 'warning'],
                default => ['clipboard-document-check', 'gray'],
            };

            return $action->icon('heroicon-o-'.$icon)->color($color);
        }, static::decisions());
    }

    public static function filteredUrl(string $filter, string $value): string
    {
        return static::getUrl(parameters: ['filters' => [$filter => ['value' => $value]]]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $sections = [
            Section::make(__('admin.records.information'))->columns(['md' => 2, 'xl' => 3])->columnSpanFull()
                ->schema(array_map(fn (string $field) => TextEntry::make($field)
                    ->label(static::fieldLabel($field))
                    ->badge(str_ends_with($field, 'status'))
                    ->color(fn (mixed $state): ?string => str_ends_with($field, 'status') ? static::statusColor($state) : null)
                    ->formatStateUsing(fn (mixed $state, Model $record) => static::displayField($field, $state, $record)),
                    array_unique([...static::$columns, ...static::$details]))),
        ];
        if ($details = static::relatedDetails()) {
            $sections[] = Section::make(__('admin.records.related'))->columnSpanFull()->schema($details);
        }

        return $schema->components($sections);
    }

    private static function fieldLabel(string $field): string
    {
        return match ($field) {
            'propertyType.name_en' => __('Property Type'),
            'name_ar' => __('Arabic label'),
            'name_en' => __('English label'),
            default => __(str($field)->headline()->toString()),
        };
    }

    private static function displayField(string $field, mixed $state, Model $record): mixed
    {
        if ($field === 'propertyType.name_en' && $record->propertyType) {
            return static::catalogLabel($record->propertyType);
        }

        return static::displayState($field, $state);
    }

    protected static function displayState(string $field, mixed $state): mixed
    {
        if ($state instanceof \DateTimeInterface) {
            return Carbon::instance($state)->locale(app()->getLocale())->isoFormat('LLL');
        }

        if (is_bool($state)) {
            return $state ? __('admin.values.yes') : __('admin.values.no');
        }

        if ($state instanceof \BackedEnum || (is_string($state) && (str_ends_with($field, 'status')
            || in_array($field, ['purpose', 'subject_type', 'organization_type', 'data_type', 'location_type'], true)))) {
            return static::enumLabel($state instanceof \BackedEnum ? $state->value : $state);
        }

        return $state;
    }

    protected static function enumLabel(string $value): string
    {
        $key = 'admin.values.'.$value;

        return Lang::has($key) ? __($key) : __(str($value)->headline()->toString());
    }

    protected static function statusColor(mixed $value): string
    {
        return match ($value instanceof \BackedEnum ? $value->value : $value) {
            'active', 'approved', 'available', 'published', 'resolved', 'verified' => 'success',
            'open', 'pending', 'pending_review', 'reserved', 'under_review' => 'warning',
            'rejected', 'revoked', 'suspended' => 'danger',
            default => 'gray',
        };
    }

    protected static function catalogLabel(Model $record): string
    {
        $preferred = app()->isLocale('ar') ? 'name_ar' : 'name_en';
        $fallback = $preferred === 'name_ar' ? 'name_en' : 'name_ar';

        return $record->{$preferred} ?: ($record->{$fallback} ?: ($record->code ?? __('admin.values.unavailable')));
    }

    protected static function enumFilter(string $field, array $values): SelectFilter
    {
        return SelectFilter::make($field)->label(__(str($field)->headline()->toString()))
            ->options(array_combine($values, array_map(fn (string $value) => static::enumLabel($value), $values)));
    }

    protected static function relatedDetails(): array
    {
        return [];
    }

    protected static function trustHistory(string $subject): TextEntry
    {
        return TextEntry::make('status_history')->label(__('Status history'))->state(fn (Model $record) => DB::table('trust_audit_entries')->where('subject_type', $subject)
            ->where('subject_id', $record->getKey())->latest('id')->limit(20)->get()
            ->map(fn ($row) => Carbon::parse($row->created_at)->locale(app()->getLocale())->isoFormat('LLL')
                .' · '.static::enumLabel($row->from_status ?? 'unavailable').' → '.static::enumLabel($row->to_status)
                .' · #'.$row->actor_id)->all()
        )->listWithLineBreaks();
    }

    protected static function decisions(): array
    {
        return [];
    }

    protected static function decision(string $name, callable $available, callable $perform, int $max = 500, bool $reason = true): Action
    {
        return Action::make($name)->label(__(str($name)->headline()->toString()))
            ->visible($available)->authorize(fn (Model $record) => static::canView($record))
            ->requiresConfirmation()
            ->schema($reason ? [Textarea::make('reason')->label(__('Reason'))->required()->maxLength($max)->rules(['not_regex:/\x00/'])] : [])
            ->action(function (Model $record, array $data) use ($perform, $available): void {
                abort_unless(static::permitted(), 403);
                $fresh = static::getEloquentQuery()->findOrFail($record->getKey());
                if (! $available($fresh)) {
                    $record->refresh();
                    Notification::make()->title(__('The record has changed. Refresh and try again.'))->warning()->send();

                    return;
                }
                try {
                    $perform(auth('web')->user(), $fresh, $data['reason'] ?? null);
                } catch (HttpExceptionInterface $exception) {
                    if ($exception->getStatusCode() !== 409) {
                        throw $exception;
                    }
                    $record->refresh();
                    Notification::make()->title(__('The record has changed. Refresh and try again.'))->warning()->send();

                    return;
                }
                $record->refresh();
                Notification::make()->title(__('Decision recorded'))->success()->send();
            });
    }
}
