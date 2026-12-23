<?php

namespace App\Filament\Resources;

use App\Actions\ManageAccountStatus;
use App\Enums\AuthorizationPermission as Permission;
use App\Enums\AuthorizationRole;
use App\Filament\Pages\ListUser;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Filters\SelectFilter;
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
            TextEntry::make('canonical_roles')->state(fn (User $record) => $record->roles()->where('guard_name', 'web')->pluck('name')->all())->listWithLineBreaks(),
            TextEntry::make('status_history')->state(fn (User $record) => DB::table('account_status_history')->where('user_id', $record->id)->latest('id')->limit(20)->get()
                ->map(fn ($row) => "$row->created_at ? $row->from_status ? $row->to_status ? #$row->actor_id")->all())->listWithLineBreaks(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListUser::route('/')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->filters([SelectFilter::make('status')->options(['active' => 'Active', 'suspended' => 'Suspended']),
            TernaryFilter::make('email_verified_at')->nullable()->label(__('Email verified')),
            SelectFilter::make('role')->options(array_column(AuthorizationRole::userRoles(), 'value', 'value'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($query, $role) => $query->whereHas('roles', fn ($roles) => $roles->where('name', $role)->where('guard_name', 'web'))))]);
    }

    protected static function decisions(): array
    {
        return [
            static::decision('activate', fn (User $user) => $user->status === 'suspended',
                fn (User $actor, User $user, string $reason) => app(ManageAccountStatus::class)->execute($actor, $user, 'active', $reason)),
            static::decision('suspend', fn (User $user) => $user->status === 'active',
                fn (User $actor, User $user, string $reason) => app(ManageAccountStatus::class)->execute($actor, $user, 'suspended', $reason)),
        ];
    }
}
