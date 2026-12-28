<?php

namespace Tests\Feature;

use App\Actions\ManageListing;
use App\Enums\AuthorizationRole;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListingLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const API = '/api/v1/advertiser/listings';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_approval_uses_exact_utc_boundary_and_legacy_routes_cannot_bypass_it(): void
    {
        $this->travelTo(Carbon::parse('2026-03-07 15:00:00.123456', 'America/New_York'));
        [$owner, $property, $path, $public] = $this->draft();
        $review = '/api/v1/admin/listings/'.basename($path);
        $legacy = '/api/v1/properties/'.$property->id;

        $this->getJson($public)->assertNotFound();
        $this->getJson($legacy)->assertNotFound();
        $this->patchJson($path, ['price' => '125.00'])->assertOk();
        $this->getJson($path.'/history/prices')->assertOk()->assertJsonPath('data.0.old_currency_id', $this->currencyId());
        $this->postJson($path.'/submit')->assertOk();
        $this->postJson($review.'/approve', ['reason' => 'Reviewed.'])->assertForbidden();
        $this->postJson($review.'/approve', [])->assertForbidden();
        $this->postJson('/api/v1/admin/listings/999999/approve', ['reason' => 'Reviewed.'])->assertForbidden();
        $this->postJson('/api/v1/admin/renewals/999999/reject', ['reason' => 'Reviewed.'])->assertForbidden();
        $this->actingAsPanel($this->reviewer())->postJson($review.'/approve', ['reason' => 'Reviewed.'])
            ->assertOk()->assertJsonPath('data.published_at', '2026-03-07T20:00:00.123456Z')
            ->assertJsonPath('data.expires_at', '2026-03-22T20:00:00.123456Z');
        $this->postJson($review.'/approve', ['reason' => 'Repeat.'])->assertConflict();

        $this->actingAs($owner, 'web')->patchJson($path, ['title' => 'Changed after moderation'])->assertConflict();
        $this->postJson($path.'/renew')->assertConflict();
        $this->getJson($public)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonMissingPath('data.contact_phone')->assertJsonMissingPath('data.private_latitude')
            ->assertJsonMissingPath('data.description');
        $this->getJson($legacy)->assertOk()->assertJsonPath('data.price', '125.00')->assertJsonMissingPath('data.title');

        $this->travelTo(Carbon::parse('2026-03-22T20:00:00.123455Z'));
        $this->getJson($public)->assertOk();
        $this->travelTo(Carbon::parse('2026-03-22T20:00:00.123456Z'));
        $this->withHeader('If-None-Match', '*')->getJson($public)->assertNotFound();
        $this->getJson($legacy)->assertNotFound();
        $this->getJson('/api/v1/listings')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('listings', ['id' => basename($path), 'publication_status' => 'published']);

        $this->artisan('listings:expire')->assertSuccessful();
        $this->artisan('listings:expire')->assertSuccessful();
        $this->assertSame(1, DB::table('listing_status_history')->where('new_status', 'expired')->count());
        $this->assertDatabaseHas('properties', ['id' => $property->id, 'deleted_at' => null]);
    }

    public function test_renewal_is_explicit_reviewed_and_blocked_after_closure_or_loss_of_availability(): void
    {
        $this->travelTo(Carbon::parse('2026-06-01T10:00:00Z'));
        [$owner, $property, $path, $public] = $this->draft();
        $reviewer = $this->reviewer();
        $this->postJson($path.'/submit')->assertOk();
        $this->actingAsPanel($reviewer)->postJson('/api/v1/admin/listings/'.basename($path).'/approve', ['reason' => 'Reviewed.'])->assertOk();

        $this->travel(360)->hours();
        $this->actingAs($owner, 'web');
        $renewal = $this->postJson($path.'/renew')->assertCreated()->json('data.id');
        $this->postJson($path.'/renew')->assertConflict();
        try {
            DB::transaction(fn () => ListingRenewal::findOrFail($renewal)->replicate()->save());
            $this->fail('The database must reject a second pending renewal.');
        } catch (QueryException $exception) {
            $this->assertContains($exception->errorInfo[0], ['23000', '23505']);
        }
        $this->getJson($public)->assertNotFound();
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/renewals/{$renewal}/reject", ['reason' => 'Proof outdated.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->getJson($public)->assertNotFound();

        $this->actingAs($owner, 'web');
        $renewal = $this->postJson($path.'/renew')->assertCreated()->json('data.id');
        $property->forceFill(['availability_status' => 'sold'])->save();
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/renewals/{$renewal}/approve", ['reason' => 'Reviewed.'])->assertConflict();
        $property->forceFill(['availability_status' => 'available'])->save();
        $this->travel(2)->hours();
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/renewals/{$renewal}/approve", ['reason' => 'Reviewed.'])
            ->assertOk()->assertJsonPath('data.new_expires_at', '2026-07-01T12:00:00.000000Z');
        $this->getJson($public)->assertOk();

        $this->actingAs($owner, 'web')->postJson($path.'/close', ['reason' => 'Owner closed the offer.'])->assertOk();
        $this->travel(361)->hours();
        $this->postJson($path.'/renew')->assertConflict();
        $this->getJson($public)->assertNotFound();
    }

    public function test_assignment_is_tenant_scoped_and_suspension_invalidates_public_access(): void
    {
        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $organization = $this->organization($admin, 'first');
        $other = $this->organization($admin, 'second');
        $adminMembership = $organization->memberships()->create(['user_id' => $admin->id, 'membership_status' => 'active']);
        $adminMembership->assignRole(AuthorizationRole::CompanyAdmin);
        $member = $organization->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $member->assignRole(AuthorizationRole::CompanyEmployee);
        $foreign = $other->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $foreign->assignRole(AuthorizationRole::CompanyEmployee);
        $property = Property::factory()->create(['organization_id' => $organization->id, 'availability_status' => 'available']);
        $listing = $this->actingAs($admin, 'web')->postJson(self::API, $this->payload($property))->assertCreated()->json('data');
        $path = self::API.'/'.$listing['id'];
        $public = '/api/v1/listings/'.$listing['slug'];

        $this->putJson($path.'/assignments/'.$foreign->id)->assertNotFound();
        $this->actingAs($employee, 'web')->postJson($path.'/submit')->assertNotFound();
        $this->patchJson($path, ['price' => 'invalid'])->assertNotFound();
        $this->postJson($path.'/close', [])->assertNotFound();
        $this->actingAs($admin, 'web')->putJson($path.'/assignments/'.$member->id)->assertNoContent();
        $this->actingAs($employee, 'web')->postJson($path.'/submit')->assertOk();
        $review = '/api/v1/admin/listings/'.$listing['id'];
        $this->actingAsPanel($this->reviewer())->postJson($review.'/approve', ['reason' => 'Reviewed.'])->assertOk();
        $this->getJson($public)->assertOk();
        $organization->forceFill(['status' => 'suspended'])->save();
        $this->getJson($public)->assertNotFound();
        $organization->forceFill(['status' => 'active'])->save();
        $this->postJson($review.'/suspend', ['reason' => 'Policy review.'])->assertOk();
        $this->getJson($public)->assertNotFound();
        $this->getJson('/api/v1/properties/'.$property->id)->assertNotFound();
    }

    public function test_rejected_listing_requires_an_edit_and_a_new_review_before_publication(): void
    {
        [$owner, $property, $path, $public] = $this->draft();
        $review = '/api/v1/admin/listings/'.basename($path);
        $this->postJson($path.'/submit')->assertOk();
        $this->actingAsPanel($this->reviewer())->postJson($review.'/reject', [])->assertUnprocessable();
        $this->postJson($review.'/reject', ['reason' => 'Verify the advertiser relationship.'])
            ->assertOk()->assertJsonPath('data.publication_status', 'rejected')->assertJsonPath('data.published_at', null);
        $this->getJson($public)->assertNotFound();
        $this->getJson('/api/v1/properties/'.$property->id)->assertNotFound();
        $this->actingAs($owner, 'web')->postJson($path.'/submit')->assertConflict();
        $this->patchJson($path, ['advertiser_relationship' => 'Authorized representative'])
            ->assertOk()->assertJsonPath('data.publication_status', 'draft');
        $this->postJson($path.'/submit')->assertOk();
        $this->getJson($path.'/history/reviews')->assertOk()->assertJsonPath('data.0.decision', 'rejected');
    }

    public function test_legacy_price_bounds_are_checked_before_querying_listings(): void
    {
        $url = '/api/v1/properties?currency_id='.$this->currencyId();

        $this->getJson($url.'&min_price=1e1000000')->assertUnprocessable()->assertJsonValidationErrors('min_price');
        $this->getJson($url.'&min_price=20&max_price=10')->assertUnprocessable()->assertJsonValidationErrors('max_price');
        $this->getJson('/api/v1/properties?min_price=10')->assertUnprocessable()->assertJsonValidationErrors('currency_id');
    }

    public function test_protected_listing_pagination_rejects_excessive_offsets(): void
    {
        [, , $path] = $this->draft();
        $this->getJson(self::API.'?page=10001')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($path.'/history?page=10001')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->actingAsPanel($this->reviewer())->getJson('/api/v1/admin/renewals?page=10001')
            ->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_action_rechecks_actor_state_and_keeps_server_controlled_fields(): void
    {
        [$owner, $property, $path] = $this->draft();
        $listing = Listing::findOrFail(basename($path));
        $action = app(ManageListing::class);
        $action->update($owner, $listing, [
            'title' => 'Updated', 'property_id' => fake()->uuid(),
            'publication_status' => 'published', 'expires_at' => now()->addYear(),
        ]);
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id, 'property_id' => $property->id, 'title' => 'Updated',
            'publication_status' => 'draft', 'expires_at' => null,
        ]);

        DB::table('users')->where('id', $owner->id)->update(['email_verified_at' => null]);
        $this->expectException(AuthorizationException::class);
        $action->submit($owner, $listing);
    }

    private function draft(): array
    {
        $owner = User::factory()->create();
        $owner->assignRole(AuthorizationRole::PropertyOwner);
        $property = Property::factory()->for($owner, 'owner')->create([
            'owner_user_id' => $owner->id, 'status' => 'published', 'availability_status' => 'available',
        ]);
        $listing = $this->actingAs($owner, 'web')->postJson(self::API, $this->payload($property))
            ->assertCreated()->assertJsonPath('data.publication_status', 'draft')->json('data');

        return [$owner, $property, self::API.'/'.$listing['id'], '/api/v1/listings/'.$listing['slug']];
    }

    private function payload(Property $property): array
    {
        return [
            'property_id' => $property->id, 'purpose' => 'sale', 'title' => 'Reviewed apartment',
            'description' => 'Description for moderation', 'advertiser_relationship' => 'owner',
            'price' => '120.00', 'currency_id' => $this->currencyId(), 'contact_phone' => '+963000000000',
        ];
    }

    private function currencyId(): int
    {
        return Currency::query()->active()->firstOrFail()->id;
    }

    private function reviewer(): User
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);

        return $reviewer;
    }

    private function organization(User $user, string $slug): Organization
    {
        return Organization::create([
            'created_by' => $user->id, 'organization_type' => 'company', 'name_ar' => $slug,
            'slug' => $slug, 'status' => 'active',
        ]);
    }
}
