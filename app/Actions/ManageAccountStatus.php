<?php

namespace App\Actions;

use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\User;
use App\Policies\TrustPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManageAccountStatus
{
    public function execute(User $actor, User $target, string $status, string $reason): void
    {
        Validator::make(compact('status', 'reason'), [
            'status' => ['required', 'in:active,suspended'],
            'reason' => ['required', 'string', 'max:500', 'not_regex:/\x00/'],
        ])->validate();

        DB::transaction(function () use ($actor, $target, $status, $reason): void {
            $accounts = User::query()->whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $reviewer = $accounts->get($actor->id);
            $account = $accounts->get($target->id);
            abort_unless($account && $reviewer && app(TrustPolicy::class)->platform($reviewer, AuthorizationPermission::ManagePlatformAccounts), 403);
            // Platform admins are provisioned and managed outside account administration.
            abort_if($account->id === $reviewer->id || $account->hasRole(AuthorizationRole::WebsiteAdmin->value, 'web'), 403);
            $previous = $account->status;
            abort_if($previous === $status || ! in_array($previous, ['active', 'suspended'], true), 409);
            $account->forceFill(['status' => $status, 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $account->id)->delete();
            DB::table('account_status_history')->insert([
                'user_id' => $account->id, 'actor_id' => $reviewer->id, 'from_status' => $previous,
                'to_status' => $status, 'reason' => $reason, 'created_at' => now(),
            ]);
        }, attempts: 3);
    }
}
