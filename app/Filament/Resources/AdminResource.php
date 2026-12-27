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
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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

        return is_string($group) ? __($group === 'Moderation' ? 'Marketplace' : $group) : $group;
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
                ->label(__(str($field)->headline()->toString()))
                ->searchable(in_array($field, static::$searchable, true))
                ->formatStateUsing(fn (mixed $state) => static::displayState($field, $state))
                ->limit(80),
            static::$columns,
        ))->defaultSort('id', 'desc')->paginated([15, 30, 50])
            ->recordActions([ViewAction::make()->fillForm([])->authorize(fn (Model $record) => static::canView($record)), ...static::decisions()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            ...array_map(fn (string $field) => TextEntry::make($field)
                ->label(__(str($field)->headline()->toString()))
                ->formatStateUsing(fn (mixed $state) => static::displayState($field, $state)),
                array_unique([...static::$columns, ...static::$details])),
            ...static::relatedDetails(),
        ]);
    }

    private static function displayState(string $field, mixed $state): mixed
    {
        $state = $state instanceof \BackedEnum ? $state->value : $state;

        return is_string($state) && (str_ends_with($field, 'status') || $field === 'purpose')
            ? __(str($state)->headline()->toString())
            : $state;
    }

    protected static function enumFilter(string $field, array $values): SelectFilter
    {
        return SelectFilter::make($field)->label(__(str($field)->headline()->toString()))
            ->options(array_combine($values, array_map(fn (string $value) => __(str($value)->headline()->toString()), $values)));
    }

    protected static function relatedDetails(): array
    {
        return [];
    }

    protected static function trustHistory(string $subject): TextEntry
    {
        return TextEntry::make('status_history')->label(__('Status history'))->state(fn (Model $record) => DB::table('trust_audit_entries')->where('subject_type', $subject)
            ->where('subject_id', $record->getKey())->latest('id')->limit(20)->get()
            ->map(fn ($row) => "$row->created_at ? $row->from_status ? $row->to_status ? #$row->actor_id")->all()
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
                    Notification::make()->title(__('The record has changed. Refresh and try again.'))->warning()->send();

                    return;
                }
                try {
                    $perform(auth('web')->user(), $fresh, $data['reason'] ?? null);
                } catch (HttpExceptionInterface $exception) {
                    if ($exception->getStatusCode() !== 409) {
                        throw $exception;
                    }
                    Notification::make()->title(__('The record has changed. Refresh and try again.'))->warning()->send();

                    return;
                }
                $record->refresh();
                Notification::make()->title(__('Decision recorded'))->success()->send();
            });
    }
}
