<?php

namespace App\Console\Commands;

use App\Authorization\PlatformIdentity;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class ProvisionWebsiteAdmin extends Command
{
    protected $signature = 'authorization:grant-website-admin
                            {user : Numeric user ID}
                            {--confirm-email= : Email of the verified account}';

    protected $description = 'Grant website administration to an explicitly identified, verified account';

    public function handle(): int
    {
        $id = filter_var($this->argument('user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $email = Str::lower(trim((string) $this->option('confirm-email')));

        if ($id === false || $email === '') {
            $this->error('Provide a numeric user ID and --confirm-email.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($id, $email): int {
            $user = User::query()->lockForUpdate()->find($id);

            if (! $user?->isActive() || ! $user->hasVerifiedEmail() || Str::lower(trim($user->email)) !== $email) {
                $this->error('The ID and email must match an active, verified account.');

                return self::FAILURE;
            }

            $role = Role::query()->where('name', AuthorizationRole::WebsiteAdmin->value)
                ->where('guard_name', AuthorizationRole::GUARD)->lockForUpdate()->first();

            if (! $role || $role->permissions()->whereIn('name', [
                AuthorizationPermission::AccessPlatformAdmin->value, AuthorizationPermission::AccessAdminPanel->value,
            ])->where('guard_name', AuthorizationRole::GUARD)->count() !== 2) {
                $this->error('Run AuthorizationSeeder before provisioning an administrator.');

                return self::FAILURE;
            }

            if (PlatformIdentity::marketplaceAffiliation(User::query()->whereKey($id))->exists()) {
                $this->error('Provision a dedicated account without marketplace registration, marketplace roles, or organization memberships.');

                return self::FAILURE;
            }
            if ($user->hasRole($role)) {
                return self::SUCCESS;
            }
            $user->assignRole($role);
            PlatformIdentity::invalidateSessions($user);
            DB::afterCommit(fn () => Log::notice('Website admin role granted by console operator.', ['user_id' => $id]));

            $this->info("Website admin role granted to user ID {$id}.");

            return self::SUCCESS;
        });
    }
}
