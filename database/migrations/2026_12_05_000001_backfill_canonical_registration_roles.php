<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (['seeker' => 'property_seeker', 'owner' => 'property_owner'] as $oldName => $newName) {
                $oldRole = DB::table('permission_roles')->where('name', $oldName)->where('guard_name', 'web')->value('id');

                if ($oldRole === null) {
                    continue;
                }

                $newRole = DB::table('permission_roles')->where('name', $newName)->where('guard_name', 'web')->value('id');

                if ($newRole === null) {
                    $newRole = DB::table('permission_roles')->insertGetId([
                        'name' => $newName,
                        'guard_name' => 'web',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('model_has_roles')
                    ->join('users', 'users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.role_id', $oldRole)
                    ->where('model_has_roles.model_type', User::class)
                    ->whereNull('users.deleted_at')
                    ->select('model_has_roles.model_id')
                    ->chunkById(500, function ($assignments) use ($newRole): void {
                        DB::table('model_has_roles')->insertOrIgnore($assignments->map(fn ($assignment) => [
                            'role_id' => $newRole,
                            'model_type' => User::class,
                            'model_id' => $assignment->model_id,
                        ])->all());
                    }, 'model_has_roles.model_id', 'model_id');
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve canonical assignments that may also have been granted legitimately after deployment.
    }
};
