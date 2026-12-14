<?php

namespace Tests\Feature;

use App\Actions\SaveProperty;
use App\Enums\AuthorizationRole;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostgresPropertyConcurrencyTest extends TestCase
{
    public function test_property_write_waits_for_organization_and_rechecks_revoked_membership(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires independent PostgreSQL sessions.');
        }

        $schema = 'property_concurrency_'.bin2hex(random_bytes(8));
        DB::statement("CREATE SCHEMA {$schema}");
        $connection = config('database.connections.pgsql');
        $connection['search_path'] = $schema;
        config(['database.connections.property_writer' => $connection, 'database.connections.membership_writer' => $connection]);
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('property_writer');
        $membershipWriter = DB::connection('membership_writer');

        try {
            $this->artisan('migrate')->assertSuccessful();
            $this->seed(AuthorizationSeeder::class);
            $user = User::factory()->create();
            $organization = Organization::create([
                'created_by' => $user->id, 'organization_type' => 'company',
                'name_ar' => 'Test', 'slug' => 'concurrency-test', 'status' => 'active',
            ]);
            $member = $organization->memberships()->create(['user_id' => $user->id, 'membership_status' => 'active']);
            $member->assignRole(AuthorizationRole::CompanyEmployee);
            $property = Property::factory()->create(['organization_id' => $organization->id]);
            $property->assignees()->attach($member->id, ['organization_id' => $organization->id, 'assigned_by' => $user->id]);

            DB::statement("SET lock_timeout = '250ms'");
            $membershipWriter->beginTransaction();
            $membershipWriter->table('organizations')->where('id', $organization->id)->lockForUpdate()->first();
            $membershipWriter->table('organization_members')->where('id', $member->id)->update(['membership_status' => 'suspended']);

            try {
                app(SaveProperty::class)->execute($user, ['total_area' => 130], $property);
                $this->fail('The property writer should contend on the organization lock.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->errorInfo[0]);
                $this->assertStringContainsString('organizations', $exception->getSql());
            }

            $membershipWriter->commit();

            try {
                app(SaveProperty::class)->execute($user, ['total_area' => 130], $property);
                $this->fail('The committed revocation must deny the property write.');
            } catch (AuthorizationException $exception) {
                $this->assertSame(404, $exception->status());
            }

            $this->assertNull($property->refresh()->total_area);
        } finally {
            if ($membershipWriter->transactionLevel() > 0) {
                $membershipWriter->rollBack();
            }
            DB::purge('membership_writer');
            DB::purge('property_writer');
            DB::setDefaultConnection($default);
            DB::statement("DROP SCHEMA {$schema} CASCADE");
        }
    }
}
