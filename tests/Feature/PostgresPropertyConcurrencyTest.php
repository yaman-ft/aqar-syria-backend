<?php

namespace Tests\Feature;

use App\Actions\ManageContactRequest;
use App\Actions\ManageListing;
use App\Actions\ManagePreferences;
use App\Actions\ManagePropertyMedia;
use App\Actions\ManageVerification;
use App\Actions\SaveListingFavorite;
use App\Actions\SaveProperty;
use App\Enums\AuthorizationRole;
use App\Enums\ListingStatus;
use App\Models\Currency;
use App\Models\ListingFavorite;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function test_media_upload_and_cover_changes_serialize_on_the_property_row(): void
    {
        $this->withIndependentWriters(function (Connection $other): void {
            $owner = User::factory()->create();
            $owner->assignRole(AuthorizationRole::PropertyOwner);
            $property = Property::factory()->for($owner, 'owner')->create(['owner_user_id' => $owner->id]);
            $action = app(ManagePropertyMedia::class);
            config(['property-media.max_images' => 2]);
            DB::statement("SET lock_timeout = '250ms'");

            $other->beginTransaction();
            $other->table('properties')->where('id', $property->id)->lockForUpdate()->first();
            $ids = [(string) Str::uuid(), (string) Str::uuid()];
            foreach ($ids as $index => $id) {
                $other->table('media')->insert([
                    'id' => $id, 'property_id' => $property->id, 'type' => 'image', 'url' => "urn:uuid:{$id}",
                    'storage_disk' => 'property-media', 'storage_path' => "images/{$id}.webp",
                    'thumbnail_path' => "images/{$id}-thumb.webp", 'is_cover' => $index === 0,
                    'mime_type' => 'image/webp', 'file_size' => 100, 'width' => 32, 'height' => 24,
                ]);
            }
            $file = UploadedFile::fake()->createWithContent('test.jpg', 'Processing must not run.');
            try {
                $action->upload($owner, $property, [$file], null);
                $this->fail('The second upload should contend on the property lock.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->errorInfo[0]);
                $this->assertStringContainsString('properties', $exception->getSql());
            }
            $other->commit();
            try {
                $action->upload($owner, $property, [$file], null);
                $this->fail('The newly committed images must count against the limit.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }

            $other->beginTransaction();
            $other->table('properties')->where('id', $property->id)->lockForUpdate()->first();
            try {
                $action->cover($owner, $property, $ids[1]);
                $this->fail('A competing cover change must wait on the property lock.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->errorInfo[0]);
            }
            $other->commit();
            $action->cover($owner, $property, $ids[1]);
            try {
                $other->table('media')->where('id', $ids[0])->update(['is_cover' => true]);
                $this->fail('The database must reject two covers.');
            } catch (QueryException $exception) {
                $this->assertSame('23505', $exception->errorInfo[0]);
            }
            $this->assertSame($ids[1], $property->media()->managedImages()->where('is_cover', true)->sole()->id);
        });
    }

    public function test_competing_preference_writers_serialize_limit_and_default_changes(): void
    {
        $this->withIndependentWriters(function (Connection $other): void {
            $this->seed(ReferenceDataSeeder::class);
            $user = User::factory()->create();
            $user->assignRole(AuthorizationRole::PropertySeeker);
            $location = Location::publicReference()->firstOrFail();
            $location->update(['requires_client_confirmation' => false]);
            $data = ['purpose' => 'rent', 'property_type_id' => PropertyType::firstOrFail()->id, 'location_ids' => [$location->id]];
            config(['preferences.max_profiles_per_user' => 2]);
            $action = app(ManagePreferences::class);
            $first = $action->execute($user, 'save', input: $data);
            $primary = DB::getDefaultConnection();
            DB::statement("SET lock_timeout = '200ms'");
            foreach (['save', 'default'] as $operation) {
                DB::setDefaultConnection($other->getName());
                $other->beginTransaction();
                try {
                    $second = $operation === 'save' ? $action->execute($user, 'save', input: $data)
                        : $action->execute($user, 'default', (string) $second->id);
                    DB::setDefaultConnection($primary);
                    try {
                        $action->execute($user, $operation, $operation === 'default' ? (string) $first->id : null, $data);
                        $this->fail('Expected contention on user row.');
                    } catch (QueryException $exception) {
                        $this->assertSame('55P03', $exception->errorInfo[0]);
                        $this->assertStringContainsString('users', $exception->getSql());
                    }
                    $other->commit();
                } finally {
                    DB::setDefaultConnection($primary);
                }
                if ($operation === 'save') {
                    try {
                        $action->execute($user, 'save', input: $data);
                        $this->fail('Expected the committed profile to consume the last slot.');
                    } catch (ValidationException $exception) {
                        $this->assertArrayHasKey('preferences', $exception->errors());
                    }
                } else {
                    $this->assertTrue($second->refresh()->is_default);
                    $action->execute($user, 'default', (string) $first->id);
                    $this->assertSame($first->id, $user->preferences()->where('is_default', true)->sole()->id);
                }
            }
        });
    }

    public function test_favorite_and_contact_writes_serialize_across_postgres_connections(): void
    {
        $this->withIndependentWriters(function (Connection $other): void {
            $this->seed(ReferenceDataSeeder::class);
            $seeker = User::factory()->create();
            $seeker->assignRole(AuthorizationRole::PropertySeeker);
            $owner = User::factory()->create();
            $owner->assignRole(AuthorizationRole::PropertyOwner);
            $property = Property::factory()->for($owner, 'owner')->create(['owner_user_id' => $owner->id, 'availability_status' => 'available']);
            $listingAction = app(ManageListing::class);
            $listing = $listingAction->create($owner, [
                'property_id' => $property->id, 'title' => 'Concurrent listing', 'description' => 'Reviewed',
                'purpose' => 'sale', 'price' => '100', 'advertiser_relationship' => 'owner',
                'currency_id' => Currency::firstOrFail()->id,
            ]);
            $published = now('UTC');
            $listing->forceFill(['publication_status' => 'published', 'approved_at' => $published,
                'published_at' => $published, 'expires_at' => $published->copy()->addHours(360), 'approved_by' => $owner->id])->save();
            $favorite = fn () => app(SaveListingFavorite::class)->execute($seeker, $listing->id);
            $contact = fn () => app(ManageContactRequest::class)->create($seeker, $listing->id, 'Concurrent contact request');
            $primary = DB::getDefaultConnection();
            DB::statement("SET lock_timeout = '250ms'");

            foreach ([$favorite, $contact] as $write) {
                DB::setDefaultConnection($other->getName());
                $other->beginTransaction();
                try {
                    $first = $write();
                    DB::setDefaultConnection($primary);
                    try {
                        $write();
                        $this->fail('Expected a competing write to wait for the property lock.');
                    } catch (QueryException $exception) {
                        $this->assertSame('55P03', $exception->errorInfo[0]);
                    }
                    $other->commit();
                } finally {
                    DB::setDefaultConnection($primary);
                }

                if ($first instanceof ListingFavorite) {
                    $this->assertSame($first->id, $write()->id);
                    $table = 'listing_favorites';
                } else {
                    try {
                        $write();
                        $this->fail('Expected open request conflict.');
                    } catch (HttpException $exception) {
                        $this->assertSame(409, $exception->getStatusCode());
                    }
                    $table = 'contact_requests';
                }
                $this->assertDatabaseCount($table, 1);
                $duplicate = collect($other->table($table)->first())->except('id')->all();
                try {
                    $other->table($table)->insert($duplicate);
                    $this->fail('Expected the database to reject duplicate rows.');
                } catch (QueryException $exception) {
                    $this->assertSame('23505', $exception->errorInfo[0]);
                }
            }
        });
    }

    public function test_verification_submissions_and_reviews_serialize_on_the_subject(): void
    {
        $this->withIndependentWriters(function (Connection $other): void {
            $user = User::factory()->create();
            $admin = User::factory()->create();
            $admin->assignRole(AuthorizationRole::WebsiteAdmin);
            $disk = Storage::fake('verification-documents');
            $action = app(ManageVerification::class);
            $file = UploadedFile::fake()->createWithContent('fixture.pdf', 'test fixture');
            $primary = DB::getDefaultConnection();
            DB::statement("SET lock_timeout = '250ms'");

            foreach (['submit', 'review'] as $step) {
                DB::setDefaultConnection($other->getName());
                $other->beginTransaction();
                try {
                    $record = $step === 'submit'
                        ? $action->submit($user, 'user', $user->id, [$file])
                        : $action->review($admin, $record->id, 'approve', null);
                    DB::setDefaultConnection($primary);
                    try {
                        $step === 'submit'
                            ? $action->submit($user, 'user', $user->id, [$file])
                            : $action->review($admin, $record->id, 'reject', 'Concurrent review');
                        $this->fail('Expected subject row contention.');
                    } catch (QueryException $exception) {
                        $this->assertSame('55P03', $exception->errorInfo[0]);
                    }
                    $other->commit();
                } finally {
                    DB::setDefaultConnection($primary);
                }
            }

            $this->assertDatabaseCount('verification_requests', 1);
            $this->assertDatabaseCount('trust_audit_entries', 1);
            $this->assertCount(1, $disk->allFiles());
            $this->assertDatabaseHas('verification_requests', ['id' => $record->id, 'status' => 'verified']);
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
