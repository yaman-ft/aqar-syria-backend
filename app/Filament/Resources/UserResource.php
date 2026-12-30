<?php

namespace App\Filament\Resources;

use App\Actions\ManageAccountStatus;
use App\Enums\AccountCategory;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\AuthorizationRole;
use App\Filament\DashboardMetrics;
use App\Filament\Pages\ListUser;
use App\Filament\Pages\ViewUser;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class UserResource extends AdminResource
{
    protected static ?string $model = User::class;

    protected static Permission $permission = Permission::ManagePlatformAccounts;

    protected static array $columns = ['id', 'name', 'email', 'status', 'email_verified_at'];

    protected static array $details = ['created_at', 'last_login_at'];

    protected static array $searchable = ['name', 'email'];

    protected static string|\UnitEnum|null $navigationGroup = 'Accounts';

    protected static function relatedDetails(): array
    {
        return [
            TextEntry::make('canonical_roles')->label(__('Canonical roles'))->state(fn (User $record) => $record->roles()
                ->where('guard_name', 'web')->pluck('name')->map(fn ($role) => static::enumLabel($role))->all())->badge(),
            TextEntry::make('account_category')->label(__('Account category'))->state(fn (User $record) => $record->accountCategory()?->value ?? 'legacy_unknown')->badge(),
            TextEntry::make('account_state')->label(__('Account state'))->state(fn (User $record) => $record->hasAccountConflict() ? 'legacy_conflict' : ($record->isActive() ? 'active' : 'inactive'))->badge(),
            TextEntry::make('organization_memberships')->label(__('Organization memberships'))->state(fn (User $record) => $record->organizations()->count()),
            TextEntry::make('status_history')->label(__('Status history'))->state(fn (User $record) => DB::table('account_status_history')
                ->where('user_id', $record->id)->latest('id')->limit(20)->get()
                ->map(fn ($row) => $row->created_at.' · '.static::enumLabel($row->from_status).' → '.static::enumLabel($row->to_status)
                    .' · #'.$row->actor_id)->all())->listWithLineBreaks(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListUser::route('/'), 'view' => ViewUser::route('/{record}')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([static::enumFilter('status', ['active', 'suspended']),
            Filter::make('registration')->label(__('Date range'))->schema([
                Select::make('value')->label(__('Date range'))->options(DashboardMetrics::periods()),
            ])->query(function (Builder $query, array $data): Builder {
                $period = $data['value'] ?? null;
                $now = now('UTC');

                return is_string($period) || is_int($period)
                    ? $query->whereBetween('created_at', [DashboardMetrics::start($now, DashboardMetrics::selection($period)), $now])
                    : $query;
            }),
            TernaryFilter::make('email_verified_at')->nullable()->label(__('Email verified')),
            static::enumFilter('role', array_column(AuthorizationRole::userRoles(), 'value'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($query, $role) => $query->whereHas('roles', fn ($roles) => $roles->where('name', $role)->where('guard_name', 'web')))),
            static::enumFilter('account_category', array_column(AccountCategory::cases(), 'value'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($query, $category) => $query->where('account_category', $category))),
        ]);
    }

    protected static function decisions(): array
    {
        return [
            static::decision('activate', fn (User $user) => $user->status === 'suspended' && ! $user->hasRole(AuthorizationRole::WebsiteAdmin),
                fn (User $actor, User $user, string $reason) => app(ManageAccountStatus::class)->execute($actor, $user, 'active', $reason)),
            static::decision('suspend', fn (User $user) => $user->status === 'active' && ! $user->hasRole(AuthorizationRole::WebsiteAdmin),
                fn (User $actor, User $user, string $reason) => app(ManageAccountStatus::class)->execute($actor, $user, 'suspended', $reason)),
        ];
    }
}
