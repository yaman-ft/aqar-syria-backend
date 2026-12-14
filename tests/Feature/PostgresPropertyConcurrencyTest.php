<?php

namespace Tests\Feature;

use App\Actions\ManageListing;
use App\Actions\SaveProperty;
use App\Enums\AuthorizationRole;
use App\Enums\ListingStatus;
use App\Models\Currency;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PostgresPropertyConcurrencyTest extends TestCase
{
    public function test_property_write_waits_for_organization_and_rechecks_revoked_membership(): void
    {
        $this->withIndependentWriters(function (Connection $membershipWriter): void {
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
        });
    }

    public function test_listing_approval_and_expiration_recheck_state_after_competing_row_locks(): void
    {
        $this->withIndependentWriters(function (Connection $other): void {
            $this->seed(ReferenceDataSeeder::class);
            $owner = User::factory()->create();
            $owner->assignRole(AuthorizationRole::PropertyOwner);
            $reviewer = User::factory()->create();
            $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
            $property = Property::factory()->for($owner, 'owner')->create([
                'owner_user_id' => $owner->id, 'availability_status' => 'available',
            ]);
            $action = app(ManageListing::class);
            $listing = $action->create($owner, [
                'property_id' => $property->id, 'title' => 'Apartment', 'description' => 'Review',
                'purpose' => 'sale', 'advertiser_relationship' => 'owner', 'price' => '12.00',
                'currency_id' => Currency::query()->active()->firstOrFail()->id,
            ]);
            $action->submit($owner, $listing);

            DB::statement("SET lock_timeout = '250ms'");
            $other->beginTransaction();
            $other->table('listings')->where('id', $listing->id)->lockForUpdate()->first();
            try {
                $action->moderate($reviewer, $listing, ListingStatus::Published, 'Reviewed.');
                $this->fail('A competing writer should block publication.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->errorInfo[0]);
                $this->assertStringContainsString('listings', $exception->getSql());
            }
            $other->commit();
            $action->moderate($reviewer, $listing, ListingStatus::Published, 'Reviewed.');
            try {
                $action->moderate($reviewer, $listing, ListingStatus::Published, 'Duplicate.');
                $this->fail('A stale approval must be rejected.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }

            $deadline = Carbon::instance($listing->refresh()->expires_at);
            $other->beginTransaction();
            $other->table('listings')->where('id', $listing->id)->lockForUpdate()->first();
            try {
                $action->expire($listing->id, $deadline);
                $this->fail('The expiry writer should contend on the listing lock.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->errorInfo[0]);
            }
            $other->commit();
            $action->expire($listing->id, $deadline);
            $action->expire($listing->id, $deadline);
            $this->assertDatabaseCount('listing_reviews', 1);
            $this->assertSame(1, DB::table('listing_status_history')->where('new_status', 'expired')->count());
        });
    }

    private function withIndependentWriters(\Closure $scenario): void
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
            $scenario($membershipWriter);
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
