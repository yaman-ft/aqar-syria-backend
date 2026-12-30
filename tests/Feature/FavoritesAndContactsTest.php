<?php

namespace Tests\Feature;

use App\Actions\ManageContactRequest;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\ContactRequestStatusChange;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FavoritesAndContactsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const FAVORITES = '/api/v1/me/favorites';

    private const SENT = '/api/v1/me/contact-requests';

    private const INBOX = '/api/v1/advertiser/contact-requests';

    private User $seeker;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        $this->withHeader('Origin', 'http://localhost');
        $this->seeker = User::factory()->create();
        $this->seeker->assignRole(AuthorizationRole::PropertySeeker);
        $this->owner = User::factory()->create();
        $this->owner->assignRole(AuthorizationRole::PropertyOwner);
    }

    private function listing(?Organization $organization = null): Listing
    {
        $property = Property::factory()->for($this->owner, 'owner')->create([
            'owner_user_id' => $organization ? null : $this->owner->id,
            'organization_id' => $organization?->id,
            'availability_status' => 'available',
        ]);
        $published = now('UTC')->startOfSecond();
        $listing = new Listing;
        $listing->forceFill([
            'property_id' => $property->id, 'created_by' => $this->owner->id, 'organization_id' => $organization?->id,
            'title' => 'Reviewed home', 'slug' => fake()->uuid(), 'description' => 'Private listing description',
            'purpose' => 'sale', 'price' => '1000.00', 'advertiser_relationship' => 'owner',
            'currency_id' => Currency::firstOrFail()->id, 'publication_status' => 'published',
            'approved_by' => $this->owner->id, 'published_at' => $published, 'approved_at' => $published,
            'expires_at' => $published->copy()->addHours(360),
        ])->save();

        return $listing;
    }

    private function payload(Listing $listing): array
    {
        return ['listing_id' => $listing->id, 'message' => 'Can I discuss this listing?', 'contact_method' => 'email', 'share_contact' => true];
    }

    public function test_favorites_are_private_idempotent_and_follow_current_visibility(): void
    {
        $first = $this->listing();
        $path = self::FAVORITES.'/'.$first->id;
        $this->getJson(self::FAVORITES)->assertUnauthorized();
        $this->actingAs($this->owner)->putJson($path)->assertForbidden();
        $this->actingAs($this->seeker)->putJson($path, ['user_id' => $this->owner->id])->assertUnprocessable();
        $id = $this->putJson($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data.id');
        $this->putJson($path)->assertOk()->assertJsonPath('data.id', $id);
        $second = $this->listing();
        $this->putJson(self::FAVORITES.'/'.$second->id)->assertOk();
        $this->getJson(self::FAVORITES.'?per_page=1')->assertOk()->assertJsonPath('data.0.listing_id', $second->id);
        $this->getJson(self::FAVORITES.'?per_page=1&page=2')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->travel(16)->days();
        $this->getJson(self::FAVORITES)->assertOk()->assertJsonPath('data.1.available', false)->assertJsonPath('data.1.listing', null);
        $this->putJson($path)->assertNotFound();
        $this->travelBack();
        $this->getJson(self::FAVORITES)->assertOk()->assertJsonPath('data.1.listing.title', 'Reviewed home');
        $first->delete();
        $this->getJson(self::FAVORITES)->assertOk()->assertJsonPath('data.1.listing', null);
        $this->deleteJson($path)->assertNoContent();
        $this->deleteJson($path)->assertNoContent();
        $this->assertDatabaseCount('listing_favorites', 1);
    }

    public function test_favorite_status_uses_current_user_and_accepts_only_bounded_listing_ids(): void
    {
        $listing = $this->listing();
        $path = self::FAVORITES.'/status?listing_ids[]='.$listing->id;
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs($this->owner)->getJson($path)->assertForbidden();
        $this->actingAs($this->seeker)->putJson(self::FAVORITES.'/'.$listing->id)->assertOk();
        $this->getJson($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => ['saved_listing_ids' => [$listing->id]]]);
        $this->getJson($path.'&user_id='.$this->seeker->id)->assertUnprocessable();
        $this->getJson($path.'&listing_ids[]='.$listing->id)->assertUnprocessable();
        $this->getJson(self::FAVORITES.'/status?'.http_build_query(['listing_ids' => range(1, 51)]))->assertUnprocessable();
        $another = User::factory()->create();
        $another->assignRole('property_seeker');
        $this->actingAs($another)->getJson($path)->assertOk()->assertExactJson(['data' => ['saved_listing_ids' => []]]);
    }

    public function test_contact_consent_and_history_survive_expiration_and_closure(): void
    {
        config(['contact_requests.per_minute' => 12]);
        $listing = $this->listing();
        $payload = $this->payload($listing);
        $this->postJson(self::SENT, $payload)->assertUnauthorized();
        $this->actingAs($this->seeker)->postJson(self::SENT, array_replace($payload, ['share_contact' => false]))->assertUnprocessable();
        $this->postJson(self::SENT, $payload + ['recipient_user_id' => $this->seeker->id])->assertUnprocessable();
        $id = $this->postJson(self::SENT, $payload)->assertCreated()->assertJsonMissingPath('data.shared_contact')->json('data.id');
        $this->assertNotSame($this->seeker->email, DB::table('contact_requests')->where('id', $id)->value('shared_contact'));
        $this->postJson(self::SENT, $payload)->assertConflict();
        $this->actingAs($this->owner);
        $path = self::INBOX.'/'.$id;
        $this->getJson($path)->assertOk()->assertJsonPath('data.shared_contact', $this->seeker->email);
        $this->getJson(self::INBOX.'?status=new&listing_id='.$listing->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.shared_contact');
        $this->postJson($path.'/notes', ['body' => 'Private note'])->assertCreated()->assertJsonPath('data.notes.0.body', 'Private note');
        $this->patchJson($path.'/status', ['status' => 'contacted'])->assertOk()
            ->assertJsonPath('data.status_changes.1.actor_id', $this->owner->id);
        $this->postJson($path.'/decision', ['decision' => 'rejected'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'closed'])->assertOk();
        $this->patchJson($path.'/status', ['status' => 'contacted'])->assertConflict();
        $this->actingAs($this->seeker)->postJson(self::SENT, $payload)->assertCreated();
        $this->getJson(self::SENT.'/'.$id)->assertOk()->assertJsonPath('data.listing.title', $listing->title)
            ->assertJsonPath('data.status_changes.1.to_status', 'contacted')->assertJsonMissingPath('data.status_changes.1.actor_id');
        $this->travel(16)->days();
        $this->getJson(self::SENT.'/'.$id)->assertOk()->assertJsonPath('data.listing', null)
            ->assertJsonMissingPath('data.notes')->assertJsonMissingPath('data.shared_contact');
        $this->postJson(self::SENT, $payload)->assertNotFound();
        $this->actingAs($this->owner)->getJson($path)->assertOk();
    }

    public function test_contact_approval_discloses_only_to_requester_and_can_be_revoked(): void
    {
        $listing = $this->listing();
        $listing->forceFill(['contact_whatsapp' => '+963 999 123 456'])->save();
        $id = $this->actingAs($this->seeker)->postJson(self::SENT, $this->payload($listing))
            ->assertCreated()->assertJsonPath('data.decision', 'pending')->json('data.id');
        $sent = self::SENT.'/'.$id;
        $decision = self::INBOX.'/'.$id.'/decision';
        $this->getJson($sent)->assertOk()->assertJsonMissingPath('data.approved_contact');
        $this->postJson($decision, ['decision' => 'approved', 'consent' => true])->assertNotFound();
        $this->actingAs($this->owner)->postJson($decision, ['decision' => 'approved'])->assertUnprocessable();
        $this->postJson($decision, ['decision' => 'approved', 'consent' => true])->assertOk()
            ->assertJsonMissingPath('data.approved_contact');
        $this->postJson($decision, ['decision' => 'rejected'])->assertConflict();
        $this->assertNotSame('963999123456', DB::table('contact_requests')->where('id', $id)->value('approved_whatsapp'));
        $this->actingAs($this->seeker)->getJson($sent)->assertOk()
            ->assertJsonPath('data.approved_contact.url', 'https://wa.me/963999123456');
        $this->getJson(self::SENT)->assertOk()->assertJsonMissingPath('data.0.approved_contact');
        $this->actingAs($this->owner)->postJson($decision, ['decision' => 'revoked'])->assertOk();
        $this->actingAs($this->seeker)->getJson($sent)->assertOk()
            ->assertJsonPath('data.decision', 'revoked')->assertJsonMissingPath('data.approved_contact');
    }

    public function test_organization_scope_precedes_listing_pagination_and_dashboard_counts(): void
    {
        $organization = Organization::create([
            'created_by' => $this->owner->id, 'slug' => 'workspace-test', 'name_ar' => 'Workspace',
            'organization_type' => 'agency', 'status' => 'active',
        ]);
        $this->owner->removeRole(AuthorizationRole::PropertyOwner);
        $this->owner->forceFill(['account_category' => 'company', 'registration_intent' => 'company'])->save();
        $organization->memberships()->create([
            'user_id' => $this->owner->id, 'membership_status' => 'active',
        ])->assignRole(AuthorizationRole::CompanyAdmin);
        $tenantListing = $this->listing($organization);
        $this->listing();
        $path = '/api/v1/organizations/'.$organization->id;
        $this->actingAs($this->owner)->getJson($path.'/listings?per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $tenantListing->id);
        $this->getJson($path.'/dashboard')->assertOk()->assertJsonPath('data.total_properties', 1)
            ->assertJsonPath('data.active_listings', 1)->assertJsonPath('data.active_employees', 0);
        $this->getJson($path.'/verifications')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->seeker)->getJson($path.'/dashboard')->assertNotFound();
        $this->getJson($path.'/listings')->assertNotFound();
    }

    public function test_organization_scope_employee_grant_assignment_and_membership_revocation(): void
    {
        $organization = Organization::create(['created_by' => $this->owner->id, 'name_ar' => 'Test', 'slug' => 'org', 'organization_type' => 'company', 'status' => 'active']);
        $admin = $organization->memberships()->create(['user_id' => $this->owner->id, 'membership_status' => 'active']);
        $admin->assignRole(AuthorizationRole::CompanyAdmin);
        $developer = User::factory()->create();
        $organization->memberships()->create(['user_id' => $developer->id, 'membership_status' => 'active'])->assignRole(AuthorizationRole::Developer);
        $employee = User::factory()->create();
        $member = $organization->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $member->assignRole(AuthorizationRole::CompanyEmployee);
        $listing = $this->listing($organization);
        $this->owner->assignRole(AuthorizationRole::PropertySeeker);
        $this->actingAs($this->owner)->postJson(self::SENT, $this->payload($listing))->assertForbidden();
        $id = $this->actingAs($this->seeker)->postJson(self::SENT, $this->payload($listing))->assertCreated()->json('data.id');
        $path = self::INBOX.'/'.$id;
        $outside = User::factory()->create();
        $outside->assignRole(AuthorizationRole::PropertySeeker);
        $other = Organization::create(['created_by' => $outside->id, 'name_ar' => 'Other', 'slug' => 'other', 'organization_type' => 'company', 'status' => 'active']);
        $other->memberships()->create(['user_id' => $outside->id, 'membership_status' => 'active'])->assignRole(AuthorizationRole::CompanyAdmin);
        $this->actingAs($outside)->getJson($path)->assertNotFound();
        $this->getJson(self::SENT.'/'.$id)->assertNotFound();
        $this->actingAs($this->owner)->getJson($path)->assertOk();
        $this->actingAs($developer)->getJson($path)->assertOk();
        DB::table('listing_assignments')->insert(['listing_id' => $listing->id, 'organization_id' => $organization->id,
            'organization_member_id' => $member->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);
        $this->actingAs($employee)->getJson($path)->assertNotFound();
        $member->givePermissionTo(AuthorizationPermission::ManageAssignedContactRequests);
        $this->getJson($path)->assertOk();
        $this->patchJson($path.'/status', ['status' => 'contacted'])->assertOk();
        $member->update(['membership_status' => 'suspended']);
        $this->postJson($path.'/notes', ['body' => 'Denied'])->assertNotFound();
        $admin->update(['membership_status' => 'suspended']);
        $this->actingAs($this->owner)->getJson($path)->assertNotFound();
        $organization->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($developer)->getJson($path)->assertNotFound();
    }

    public function test_failed_status_history_write_rolls_back_contact_and_constraints_reject_invalid_ownership(): void
    {
        $listing = $this->listing();
        $contact = app(ManageContactRequest::class);
        ContactRequestStatusChange::creating(fn () => throw new \RuntimeException('status write failed'));

        try {
            $contact->create($this->seeker, $listing->id, 'Please call me about this property.');
            $this->fail('Expected status history failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('status write failed', $exception->getMessage());
        }

        $this->assertDatabaseCount('contact_requests', 0);
        try {
            DB::transaction(fn () => DB::table('listing_favorites')->insert([
                'user_id' => $this->seeker->id, 'listing_id' => 999999, 'created_at' => now(),
            ]));
            $this->fail('Expected a listing foreign-key violation.');
        } catch (QueryException $exception) {
            $this->assertStringStartsWith('23', $exception->errorInfo[0]);
        }
    }

    public function test_rate_limits_invalid_listing_and_ineligible_seeker(): void
    {
        $listing = $this->listing();
        $pending = $this->listing();
        $pending->forceFill(['publication_status' => 'pending_review'])->save();
        $this->seeker->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->seeker)->postJson(self::SENT, $this->payload($listing))->assertForbidden();
        $this->seeker->forceFill(['email_verified_at' => now(), 'status' => 'suspended'])->save();
        $this->actingAs($this->seeker)->postJson(self::SENT, $this->payload($listing))->assertForbidden();
        $this->seeker->forceFill(['status' => 'active'])->save();
        $this->actingAs($this->seeker)->postJson(self::SENT, $this->payload($pending))->assertNotFound();
        config(['contact_requests.per_minute' => 1]);
        $this->postJson(self::SENT, $this->payload($listing))->assertTooManyRequests();
        $this->assertDatabaseCount('contact_requests', 0);
    }
}
