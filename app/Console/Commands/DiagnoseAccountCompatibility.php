<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class DiagnoseAccountCompatibility extends Command
{
    protected $signature = 'accounts:diagnose-compatibility {--json : Emit machine-readable JSON}';

    protected $description = 'Report account classification and legacy compatibility conflicts without changing data.';

    public function handle(): int
    {
        $rows = User::withTrashed()->with('roles')->withCount('organizations')->orderBy('id')->get()->map(function (User $user): array {
            return [
                'id' => $user->id,
                'email' => $user->email,
                'registration_intent' => $user->registration_intent?->value,
                'account_category' => $user->accountCategory()?->value,
                'account_state' => $user->hasAccountConflict() ? 'legacy_conflict' : ($user->isActive() ? 'active' : 'inactive'),
                'organization_memberships' => $user->organizations_count,
                'authorization_roles' => $user->roles->where('guard_name', 'web')->pluck('name')->values()->all(),
            ];
        })->all();

        if ($this->option('json')) {
            $this->line((string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['ID', 'Email', 'Intent', 'Category', 'State', 'Memberships', 'Roles'], array_map(fn (array $row) => [
                $row['id'], $row['email'], $row['registration_intent'] ?? '-', $row['account_category'] ?? '-',
                $row['account_state'], $row['organization_memberships'], implode(', ', $row['authorization_roles']),
            ], $rows));
        }

        return self::SUCCESS;
    }
}
