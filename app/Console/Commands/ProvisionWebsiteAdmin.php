<?php

namespace App\Console\Commands;

use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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
                ->where('guard_name', AuthorizationRole::GUARD)->first();

            if (! $role || ! $role->permissions()->where('name', AuthorizationPermission::AccessPlatformAdmin->value)
                ->where('guard_name', AuthorizationRole::GUARD)->exists()) {
                $this->error('Run AuthorizationSeeder before provisioning an administrator.');

                return self::FAILURE;
            }

            $user->assignRole($role);

            $this->info("Website admin role granted to user ID {$id}.");

            return self::SUCCESS;
        });
    }
}
