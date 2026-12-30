<?php

namespace Tests\Feature;

use App\Actions\ManageListing;
use App\Enums\AuthorizationRole;
use App\Models\ContactRequest;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Models\VerificationRequest;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PersonalOwnerWorkspaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const API = '/api/v1/advertiser/personal/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_owner_routes_require_a_verified_owner_capability(): void
    {
        $this->getJson(self::API.'overview')->assertUnauthorized();
        $seeker = User::factory()->create();
        $seeker->assignRole(AuthorizationRole::PropertySeeker);
        $this->actingAs($seeker, 'web')->getJson(self::API.'overview')->assertForbidden();
        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole(AuthorizationRole::PropertyOwner);
        $this->actingAs($unverified, 'web')->getJson(self::API.'overview')->assertForbidden();
    }

    public function test_personal_workspace_excludes_other_owners_and_organizations_and_counts_effective_expiration(): void
    {
        $owner = $this->owner();
        $owner->assignRole(AuthorizationRole::PropertySeeker);
        $other = $this->owner();
        $company = User::factory()->create(['registration_intent' => 'company', 'account_category' => 'company']);
        $personal = Property::factory()->for($owner, 'owner')->create(['owner_user_id' => $owner->id, 'availability_status' => 'available']);
        $foreign = Property::factory()->for($other, 'owner')->create(['owner_user_id' => $other->id, 'availability_status' => 'available']);
        $organization = Organization::create([
            'created_by' => $company->id, 'organization_type' => 'company', 'name_ar' => 'Tenant',
            'slug' => 'phase16-tenant', 'status' => 'active',
        ]);
        $membership = $organization->memberships()->create(['user_id' => $company->id, 'membership_status' => 'active']);
        $membership->assignRole(AuthorizationRole::CompanyAdmin);
        $organizational = Property::factory()->for($company, 'owner')->create([
            'organization_id' => $organization->id, 'availability_status' => 'available',
        ]);
        $personalListing = $this->listing($owner, $personal);
        $foreignListing = $this->listing($other, $foreign);
        $orgListing = $this->listing($company, $organizational);
        $reviewer = User::factory()->create();
        $published = now('UTC')->subHours(361);
        foreach ([$personalListing, $foreignListing, $orgListing] as $listing) {
            $listing->forceFill([
                'publication_status' => 'published', 'published_at' => $published,
                'expires_at' => $published->copy()->addHours(360), 'approved_by' => $reviewer->id, 'approved_at' => $published,
            ])->save();
            ListingRenewal::query()->forceCreate([
                'listing_id' => $listing->id, 'requested_by' => $listing->created_by,
                'status' => 'pending', 'previous_expires_at' => $listing->expires_at, 'requested_at' => now(),
            ]);
        }

        $seeker = User::factory()->create();
        $contact = fn (Listing $listing, ?int $recipient) => ContactRequest::query()->forceCreate([
            'listing_id' => $listing->id, 'seeker_id' => $seeker->id, 'recipient_user_id' => $recipient,
            'organization_id' => $listing->organization_id, 'message' => 'A phase acceptance contact',
            'contact_method' => 'email', 'shared_contact' => $seeker->email, 'consented_at' => now(), 'status' => 'new',
        ]);
        $personalContact = $contact($personalListing, $owner->id);
        $foreignContact = $contact($foreignListing, $other->id);
        $organizationContact = $contact($orgListing, null);

        $this->actingAs($owner, 'web')->getJson(self::API.'overview')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.properties', 1)->assertJsonPath('data.expired', 1)
            ->assertJsonPath('data.published', 0)->assertJsonPath('data.pending_renewals', 1)->assertJsonPath('data.new_contacts', 1)
            ->assertJsonCount(1, 'data.recent')->assertJsonPath('data.recent.0.id', $personalListing->id);
        $this->getJson(self::API.'properties?availability_status=available')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $personal->id)
            ->assertJsonMissingPath('data.0.private_address');
        $this->getJson(self::API.'listings?status=expired')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $personalListing->id);
        $this->getJson(self::API.'renewals?status=pending')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.listing_id', $personalListing->id);
        $this->getJson(self::API.'contact-requests?status=new')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $personalContact->id)->assertJsonMissingPath('data.0.shared_contact');
        $this->getJson(self::API.'contact-requests/'.$personalContact->id)->assertOk()
            ->assertJsonPath('data.shared_contact', $seeker->email);
        $this->getJson(self::API.'contact-requests/'.$foreignContact->id)->assertNotFound();
        $this->getJson(self::API.'contact-requests/'.$organizationContact->id)->assertNotFound();

        $this->getJson(self::API.'properties/'.$foreign->id)->assertNotFound();
        $this->getJson(self::API.'properties/'.$organizational->id)->assertNotFound();
        $this->getJson(self::API.'listings/'.$foreignListing->id)->assertNotFound();
        $this->getJson(self::API.'listings/'.$orgListing->id)->assertNotFound();

        VerificationRequest::query()->forceCreate(['property_id' => $personal->id, 'submitter_id' => $owner->id, 'status' => 'pending_review']);
        $this->getJson(self::API.'properties/'.$personal->id.'/verification')->assertOk()->assertJsonPath('data.status', 'pending_review');
        $this->getJson(self::API.'properties/'.$foreign->id.'/verification')->assertNotFound();
        $this->getJson(self::API.'properties/'.$organizational->id.'/verification')->assertNotFound();
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        $owner->assignRole(AuthorizationRole::PropertyOwner);

        return $owner;
    }

    private function listing(User $owner, Property $property): Listing
    {
        return app(ManageListing::class)->create($owner, [
            'property_id' => $property->id, 'title' => 'Owner listing', 'description' => 'Description',
            'purpose' => 'sale', 'price' => '120.00', 'advertiser_relationship' => 'owner',
            'currency_id' => Currency::query()->active()->firstOrFail()->id,
        ]);
    }
}
