<?php

namespace Tests\Feature;

use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\Currency;
use App\Models\Location;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Tests\TestCase;

class PropertyMediaTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DISK = 'property-media';

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('imagewebp') || ! function_exists('exif_read_data')) {
            $this->markTestSkipped('Media tests require GD and EXIF.');
        }

        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        Storage::fake(self::DISK);
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Accept' => 'application/json']);
    }

    public function test_batch_upload_reencodes_oriented_images_and_supports_order_cover_and_removal(): void
    {
        [$owner, $property, $path] = $this->ownedProperty();
        $this->actingAs($owner, 'web');
        $photos = $this->post($path, ['images' => [$this->jpeg(true), $this->jpeg()], 'alt_text' => 'Exterior'])
            ->assertCreated()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.width', 24)->assertJsonPath('data.0.height', 32)->json('data');
        $first = $photos[0]['id'];
        $second = $photos[1]['id'];
        $record = Media::findOrFail($first);
        $disk = Storage::disk(self::DISK);
        $disk->assertExists([$record->storage_path, $record->thumbnail_path]);
        $bytes = $disk->get($record->storage_path);
        $this->assertSame('image/webp', getimagesizefromstring($bytes)['mime']);
        $this->assertStringNotContainsString('EXIF', $bytes);
        $this->assertStringNotContainsString('Exif', $bytes);
        $this->assertStringNotContainsString('GPS', $bytes);
        $this->assertArrayNotHasKey('storage_path', $photos[0]);
        $this->get($photos[0]['thumbnail_url'])->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->putJson($path.'/reorder', ['media_ids' => [$second, $first]])->assertOk()->assertJsonPath('data.0.id', $second);
        $this->putJson($path.'/reorder', ['media_ids' => [$first]])->assertUnprocessable();
        $this->putJson($path.'/'.$second.'/cover')->assertOk()->assertJsonPath('data.is_cover', true);
        $this->putJson($path.'/'.$second.'/cover')->assertOk();
        $this->assertSame(1, $property->media()->managedImages()->where('is_cover', true)->count());
        $this->patchJson($path.'/'.$first, ['alt_text' => 'Updated', 'storage_path' => 'ignored'])
            ->assertOk()->assertJsonPath('data.alt_text', 'Updated');
        $this->assertSame($record->storage_path, $record->refresh()->storage_path);

        $this->deleteJson($path.'/'.$first)->assertNoContent();
        $this->get($photos[0]['url'])->assertNotFound();
        $disk->assertMissing([$record->storage_path, $record->thumbnail_path]);
        $this->assertNotNull($record->refresh()->removed_at);
    }

    public function test_upload_rejects_bad_content_size_dimensions_and_count(): void
    {
        [$owner, , $path] = $this->ownedProperty();
        $this->actingAs($owner, 'web');
        $this->postJson($path, ['image' => 'not an upload'])->assertUnprocessable();
        $this->post($path, ['image' => UploadedFile::fake()->createWithContent('fake.jpg', '<svg/>')])->assertUnprocessable();
        $this->post($path, ['image' => UploadedFile::fake()->createWithContent('malformed.jpg', "\xff\xd8\xff\xe0\x00\x10JFIF".str_repeat("\0", 10))])->assertUnprocessable();
        $this->post($path, ['image' => $this->jpeg()->size(5121)])->assertUnprocessable();
        config(['property-media.max_dimension' => 31]);
        $this->post($path, ['image' => $this->jpeg()])->assertUnprocessable();
        config(['property-media.max_dimension' => 6000, 'property-media.max_pixels' => 700]);
        $this->post($path, ['image' => $this->jpeg()])->assertUnprocessable();
        config(['property-media.max_pixels' => 16_000_000, 'property-media.max_images' => 1]);
        $this->post($path, ['image' => $this->jpeg()])->assertCreated();
        $this->post($path, ['image' => $this->jpeg()])->assertConflict();
        $this->assertCount(2, Storage::disk(self::DISK)->allFiles());
    }

    public function test_png_and_webp_are_supported_and_thumbnails_are_resized(): void
    {
        [$owner, , $path] = $this->ownedProperty();
        $image = imagecreatetruecolor(800, 450);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $data = $this->actingAs($owner, 'web')->post($path, [
            'image' => UploadedFile::fake()->createWithContent('photo.png', $png),
        ])->assertCreated()->assertJsonPath('data.0.width', 800)->json('data.0');
        $record = Media::findOrFail($data['id']);
        $disk = Storage::disk(self::DISK);
        $thumbnail = getimagesizefromstring($disk->get($record->thumbnail_path));
        $this->assertSame([400, 225], [$thumbnail[0], $thumbnail[1]]);
        $this->post($path, [
            'image' => UploadedFile::fake()->createWithContent('photo.webp', $disk->get($record->storage_path)),
        ])->assertCreated()->assertJsonPath('data.0.mime_type', 'image/webp');
    }

    public function test_legacy_images_count_toward_the_limit_without_becoming_managed_images(): void
    {
        [$owner, $property, $path] = $this->ownedProperty();
        $legacy = Media::factory()->for($property)->create(['type' => 'image']);
        config(['property-media.max_images' => 1]);
        $this->actingAs($owner, 'web')->post($path, ['image' => $this->jpeg()])->assertConflict();
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('media', ['id' => $legacy->id, 'storage_path' => null]);
    }

    public function test_orphan_sweep_only_deletes_old_unreferenced_generated_files(): void
    {
        [$owner, , $path] = $this->ownedProperty();
        $photo = $this->actingAs($owner, 'web')->post($path, ['image' => $this->jpeg()])->assertCreated()->json('data.0');
        $record = Media::findOrFail($photo['id']);
        $disk = Storage::disk(self::DISK);
        $old = 'images/'.Str::uuid().'.webp';
        $recent = 'images/'.Str::uuid().'.webp';
        $disk->put($old, 'orphan');
        $disk->put($recent, 'in flight');
        touch($disk->path($old), now()->subDays(2)->timestamp);
        touch($disk->path($record->storage_path), now()->subDays(2)->timestamp);

        $this->artisan('property-media:clean', ['--orphaned' => true])->assertSuccessful();
        $disk->assertMissing($old);
        $disk->assertExists([$recent, $record->storage_path]);
    }

    public function test_thumbnail_storage_failure_compensates_for_the_display_write(): void
    {
        [$owner, , $path] = $this->ownedProperty();
        $disk = Storage::disk(self::DISK);
        $calls = 0;
        $adapter = \Mockery::mock($disk);
        $adapter->shouldReceive('put')->twice()->andReturnUsing(function ($name, $bytes) use ($disk, &$calls) {
            if (++$calls === 2) {
                throw UnableToWriteFile::atLocation($name);
            }

            return $disk->put($name, $bytes);
        });
        Storage::shouldReceive('disk')->with(self::DISK)->andReturn($adapter);

        $this->actingAs($owner, 'web')->post($path, ['image' => $this->jpeg()])->assertServiceUnavailable();
        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('media', 0);
    }

    public function test_database_failure_compensates_for_both_objects(): void
    {
        [$owner, , $path] = $this->ownedProperty();
        Event::listen('eloquent.creating: '.Media::class, fn (Media $image) => $image->forceFill(['property_id' => (string) Str::uuid()]));
        $this->actingAs($owner, 'web')->post($path, ['image' => $this->jpeg()])->assertInternalServerError();
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk(self::DISK)->allFiles());
    }

    public function test_failed_deletion_remains_private_and_is_retried_by_cleanup(): void
    {
        [$owner, , $path] = $this->ownedProperty();
        $photo = $this->actingAs($owner, 'web')->post($path, ['image' => $this->jpeg()])->assertCreated()->json('data.0');
        $disk = Storage::disk(self::DISK);
        $adapter = \Mockery::mock($disk);
        $adapter->shouldReceive('delete')->twice()->andReturn(false);
        Storage::set(self::DISK, $adapter);

        $this->deleteJson($path.'/'.$photo['id'])->assertNoContent();
        $this->get($photo['url'])->assertNotFound();
        $this->assertNull(Media::findOrFail($photo['id'])->files_deleted_at);
        $this->assertCount(2, $disk->allFiles());
        Storage::set(self::DISK, $disk);
        $this->artisan('property-media:clean')->assertSuccessful();
        $this->assertNotNull(Media::findOrFail($photo['id'])->files_deleted_at);
        $this->assertSame([], $disk->allFiles());
    }

    public function test_permission_assignment_and_property_boundaries(): void
    {
        [$owner, $property, $path] = $this->ownedProperty();
        $this->post($path, ['image' => $this->jpeg()])->assertUnauthorized();
        $photo = $this->actingAs($owner, 'web')->post($path, ['image' => $this->jpeg()])->assertCreated()->json('data.0');
        [, , $other] = $this->ownedProperty($owner);
        $this->deleteJson($other.'/'.$photo['id'])->assertNotFound();
        [$outsider] = $this->ownedProperty();
        $this->actingAs($outsider, 'web')->getJson($path)->assertNotFound();
        $suspended = User::factory()->create(['status' => 'suspended']);
        $this->actingAs($suspended, 'web')->post($path, ['image' => $this->jpeg()])->assertForbidden();
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified, 'web')->post($path, ['image' => $this->jpeg()])->assertForbidden();

        $manager = User::factory()->create();
        $employee = User::factory()->create();
        $organization = $this->organization($manager);
        $organization->memberships()->create(['user_id' => $manager->id, 'membership_status' => 'active'])->assignRole(AuthorizationRole::CompanyAdmin);
        $membership = $organization->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $membership->assignRole(AuthorizationRole::CompanyEmployee);
        $tenantProperty = Property::factory()->create(['organization_id' => $organization->id]);
        $tenantPath = "/api/v1/advertiser/properties/{$tenantProperty->id}/media";
        $this->actingAs($manager, 'web')->post($tenantPath, ['image' => $this->jpeg()])->assertCreated();
        $this->actingAs($employee, 'web')->getJson($tenantPath)->assertNotFound();
        $tenantProperty->assignees()->attach($membership->id, ['organization_id' => $organization->id, 'assigned_by' => $manager->id]);
        $this->post($tenantPath, ['image' => $this->jpeg()])->assertForbidden();
        $membership->givePermissionTo(AuthorizationPermission::ManageAssignedPropertyMedia);
        $this->post($tenantPath, ['image' => $this->jpeg()])->assertCreated();
        $otherOrganization = $this->organization($manager);
        $otherProperty = Property::factory()->create(['organization_id' => $otherOrganization->id]);
        $this->post("/api/v1/advertiser/properties/{$otherProperty->id}/media", ['image' => $this->jpeg()])->assertNotFound();
        $this->getJson($path)->assertNotFound();
        $this->assertDatabaseHas('media', ['property_id' => $property->id, 'id' => $photo['id']]);
    }

    public function test_submission_snapshot_controls_public_images_through_expiry_renewal_and_suspension(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01T10:00:00Z'));
        [$owner, $property, $path] = $this->ownedProperty();
        $city = Location::where('code', 'sy-damascus-city')->sole();
        $city->forceFill(['requires_client_confirmation' => false, 'public_center_latitude' => 33.51, 'public_center_longitude' => 36.29])->save();
        $property->forceFill(['location_id' => $city->id, 'location_visibility' => 'approximate'])->save();
        $this->actingAs($owner, 'web');
        $first = $this->post($path, ['image' => $this->jpeg(), 'alt_text' => 'Reviewed caption'])->assertCreated()->json('data.0.id');
        $draft = $this->postJson('/api/v1/advertiser/listings', [
            'property_id' => $property->id, 'title' => 'Apartment', 'description' => 'Description',
            'purpose' => 'sale', 'advertiser_relationship' => 'owner', 'price' => '50.00',
            'currency_id' => Currency::query()->active()->firstOrFail()->id,
        ])->assertCreated()->json('data');
        $advertiser = '/api/v1/advertiser/listings/'.$draft['id'];
        $public = '/api/v1/listings/'.$draft['slug'];
        $admin = '/api/v1/admin/listings/'.$draft['id'];
        $file = $public.'/media/'.$first.'/thumbnail';
        $this->get($file)->assertNotFound();
        $this->postJson($advertiser.'/submit')->assertOk();
        $this->get($file)->assertNotFound();
        $this->patchJson($path.'/'.$first, ['alt_text' => 'Unreviewed caption'])->assertOk();
        $second = $this->post($path, ['image' => $this->jpeg()])->assertCreated()->json('data.0.id');
        $this->putJson($path.'/'.$second.'/cover')->assertOk();

        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
        $this->getJson($admin.'/media')->assertForbidden();
        $preview = $this->actingAsPanel($reviewer)->getJson($admin.'/media')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->get($preview['url'])->assertOk();
        $this->postJson($admin.'/approve', ['reason' => 'Reviewed image snapshot.'])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonCount(1, 'data.media')
            ->assertJsonPath('data.media.0.alt_text', 'Reviewed caption')
            ->assertJsonPath('data.media.0.is_cover', true)
            ->assertJsonMissingPath('data.media.0.original_filename');
        $this->getJson('/api/v1/listings')->assertOk()->assertJsonPath('data.0.media.0.thumbnail_url', $file);
        $this->getJson('/api/v1/listings/map?north=34&south=33&east=37&west=36&location_id='.$city->parent_id)
            ->assertOk()->assertJsonPath('data.0.cover_image.id', $first)
            ->assertJsonPath('data.0.cover_image.alt_text', 'Reviewed caption')
            ->assertJsonPath('data.0.cover_image.thumbnail_url', $file)
            ->assertJsonMissingPath('data.0.cover_image.storage_path');
        $this->get($file)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($public.'/media/'.$second.'/display')->assertNotFound();

        $this->travel(360)->hours();
        $this->get($file)->assertNotFound();
        $this->artisan('listings:expire')->assertSuccessful();
        $this->assertDatabaseHas('media', ['id' => $first, 'removed_at' => null]);
        $renewal = $this->actingAs($owner, 'web')->postJson($advertiser.'/renew')->assertCreated()->json('data.id');
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/renewals/{$renewal}/approve", ['reason' => 'Reviewed.'])->assertOk();
        $this->get($file)->assertOk();
        $this->get($public.'/media/'.$second.'/display')->assertNotFound();
        $this->postJson($admin.'/suspend', ['reason' => 'New review required.'])->assertOk();
        $this->get($file)->assertNotFound();
        $this->assertDatabaseCount('listing_media', 1);
    }

    private function jpeg(bool $orientation = false): UploadedFile
    {
        $image = imagecreatetruecolor(32, 24);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        if ($orientation) {
            $tiff = "II\x2a\0".pack('V', 8).pack('v', 1).pack('vvVvv', 274, 3, 1, 6, 0).pack('V', 0);
            $app = "Exif\0\0".$tiff.'GPS private metadata';
            $bytes = substr($bytes, 0, 2)."\xff\xe1".pack('n', strlen($app) + 2).$app.substr($bytes, 2);
        }

        return UploadedFile::fake()->createWithContent($orientation ? 'private-photo.jpg' : 'photo.jpg', $bytes);
    }

    private function ownedProperty(?User $owner = null): array
    {
        if ($owner === null) {
            $owner = User::factory()->create();
            $owner->assignRole(AuthorizationRole::PropertyOwner);
        }
        $property = Property::factory()->for($owner, 'owner')->create([
            'owner_user_id' => $owner->id, 'availability_status' => 'available',
        ]);

        return [$owner, $property, "/api/v1/advertiser/properties/{$property->id}/media"];
    }

    private function organization(User $user): Organization
    {
        return Organization::create([
            'created_by' => $user->id, 'organization_type' => 'company', 'name_ar' => 'Test',
            'slug' => (string) Str::uuid(), 'status' => 'active',
        ]);
    }
}
