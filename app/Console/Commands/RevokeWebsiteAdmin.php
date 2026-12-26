<?php

namespace App\Console\Commands;

use App\Authorization\PlatformIdentity;
use App\Enums\AuthorizationRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class RevokeWebsiteAdmin extends Command
{
    protected $signature = 'authorization:revoke-website-admin {user : Numeric user ID} {--confirm-email= : Email of the target account}';

    protected $description = 'Revoke the website admin role while preserving an eligible panel administrator';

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
            $role = Role::query()->where('name', AuthorizationRole::WebsiteAdmin->value)
                ->where('guard_name', AuthorizationRole::GUARD)->lockForUpdate()->first();
            if (! $user || ! $role || Str::lower(trim($user->email)) !== $email || ! $user->hasRole($role)) {
                $this->error('The ID and email must match an account with the website admin role.');

                return self::FAILURE;
            }
            if (! PlatformIdentity::eligiblePanelUsers()->whereKeyNot($id)->exists()) {
                $this->error('An eligible administrator must remain.');

                return self::FAILURE;
            }
            $user->removeRole($role);
            PlatformIdentity::invalidateSessions($user);
            DB::afterCommit(fn () => Log::notice('Website admin role revoked by console operator.', ['user_id' => $id]));

            return self::SUCCESS;
        });
    }
}
