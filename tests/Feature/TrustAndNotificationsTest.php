<?php

namespace Tests\Feature;

use App\Actions\ManageListing;
use App\Actions\ManageVerification;
use App\Actions\QueueMarketplaceNotifications;
use App\Actions\RecordMarketplaceNotification;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Jobs\DeliverMarketplaceEvent;
use App\Jobs\SendMarketplaceEmail;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Notifications\MarketplaceUpdate;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class TrustAndNotificationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $actor;

    private User $admin;

    private const API = '/api/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        $this->actor = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(AuthorizationRole::WebsiteAdmin);
        $this->withHeader('Origin', 'http://localhost');
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->image('private-id.png', 10, 10);
    }

    public function test_private_verification_document_and_independent_decisions(): void
    {
        Storage::fake('verification-documents');
        $url = self::API.'/me/verifications';
        $this->actingAs($this->actor)->postJson($url, ['documents' => [UploadedFile::fake()->createWithContent('bad.pdf', "%PDF-1.6\njunk\n%%EOF")]])->assertUnprocessable();
        $id = $this->postJson($url, ['documents' => [$this->image()]])->assertCreated()
            ->assertJsonMissingPath('data.documents.0.path')->json('data.id');
        $document = VerificationDocument::query()->sole();
        Storage::disk('verification-documents')->assertExists($document->path);
        $download = self::API."/verifications/$id/documents/$document->id";
        $this->get($download)->assertOk()->assertDownload('verification-document.png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->getJson($download)->assertNotFound();
        $this->getJson(self::API.'/admin/verifications')->assertForbidden();
        $this->actor->assignRole(AuthorizationRole::WebsiteAdmin);
        $review = self::API."/admin/verifications/$id";
        $this->actingAsPanel($this->actor)->postJson($review.'/approve')->assertForbidden();
        $this->actingAsPanel($this->admin)->postJson($review.'/reject')->assertUnprocessable();
        $this->postJson($review.'/reject', ['reason' => 'Needs a legible document'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->actor->removeRole(AuthorizationRole::WebsiteAdmin);
        $new = $this->actingAs($this->actor)->postJson($url, ['documents' => [$this->image()]])->assertCreated()->json('data.id');
        $this->travel(61)->seconds();
        $this->postJson($url, ['documents' => [$this->image()]])->assertConflict();
        $review = self::API."/admin/verifications/$new";
        $this->actingAsPanel($this->admin)->postJson($review.'/approve')->assertOk()->assertJsonPath('data.status', 'verified');
        $this->postJson($review.'/revoke', ['reason' => 'Document expired'])->assertOk()->assertJsonPath('data.status', 'revoked');
        $audit = $this->getJson(self::API.'/admin/audit-logs')->assertOk()->assertJsonCount(3, 'data');
        $audit->assertDontSee('Document expired');
        $this->assertDatabaseCount('verification_documents', 2);
        $this->assertDatabaseCount('marketplace_notification_events', 3);
        $this->actingAs($outsider)->getJson(self::API.'/admin/audit-logs')->assertForbidden();
    }

    public function test_failed_document_write_cleans_files_and_rolls_back(): void
    {
        Storage::fake('verification-documents');
        VerificationDocument::creating(fn () => throw new RuntimeException('fixture failure'));
        try {
            app(ManageVerification::class)->submit($this->actor, 'user', $this->actor->id, [$this->image()]);
            $this->fail('Expected the transaction to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('fixture failure', $exception->getMessage());
        }
        $this->assertSame([], Storage::disk('verification-documents')->allFiles());
        $this->assertDatabaseCount('verification_requests', 0);
        $this->assertDatabaseCount('trust_audit_entries', 0);
    }

    public function test_organization_and_property_verification_uses_current_management_authority(): void
    {
        Storage::fake('verification-documents');
        $org = Organization::create(['created_by' => $this->actor->id, 'organization_type' => 'company', 'name_ar' => 'Test', 'slug' => 'trust-org', 'status' => 'active']);
        $manager = $org->memberships()->create(['user_id' => $this->actor->id, 'membership_status' => 'active']);
        $manager->assignRole(AuthorizationRole::CompanyAdmin);
        $employee = User::factory()->create();
        $org->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active'])->assignRole(AuthorizationRole::CompanyEmployee);
        $url = self::API."/organizations/$org->id/verifications";
        $this->actingAs($employee)->postJson($url, ['documents' => [$this->image()]])->assertNotFound();
        $id = $this->actingAs($this->actor)->postJson($url, ['documents' => [$this->image()]])->assertCreated()->json('data.id');
        $this->assertSame('pending_review', $org->refresh()->verification_status);
        $document = VerificationDocument::query()->sole();
        $this->actingAs($employee)->getJson(self::API."/verifications/$id/documents/$document->id")->assertNotFound();
        $this->actingAsPanel($this->admin)->postJson(self::API."/admin/verifications/$id/approve")->assertOk();
        $this->assertSame('verified', $org->refresh()->verification_status);
        $this->assertSame('active', $org->status);
        $manager->update(['membership_status' => 'suspended']);
        $this->actingAs($this->actor)->getJson(self::API."/verifications/$id/documents/$document->id")->assertNotFound();
        $personalOwner = User::factory()->create(['account_category' => 'owner']);
        $personalOwner->assignRole(AuthorizationRole::PropertyOwner);
        $listing = $this->listing(null, $personalOwner);
        $propertyUrl = self::API."/advertiser/properties/$listing->property_id/verifications";
        $this->actingAs($employee)->postJson($propertyUrl, ['documents' => [$this->image()]])->assertNotFound();
        $this->actingAs($personalOwner)->postJson($propertyUrl, ['documents' => [$this->image()]])->assertCreated();
        $this->assertSame('published', $listing->refresh()->publication_status->value);
    }

    public function test_report_is_private_and_close_does_not_suspend_listing(): void
    {
        $listing = $this->listing();
        $reporter = User::factory()->create();
        $url = self::API.'/me/reports';
        $this->actingAs($reporter)->postJson($url, ['listing_id' => $listing->id, 'reason' => 'invalid'])->assertUnprocessable();
        $payload = ['listing_id' => $listing->id, 'reason' => 'incorrect_price', 'description' => 'Private report'];
        $id = $this->postJson($url, $payload)->assertCreated()->assertJsonMissingPath('data.reporter_id')->json('data.id');
        $this->postJson($url, $payload)->assertConflict();
        $this->actingAs($this->actor)->getJson("$url/$id")->assertNotFound();
        $this->patchJson(self::API."/admin/reports/$id/status", ['status' => 'resolved', 'reason' => 'Reviewed'])->assertForbidden();
        $this->actingAsPanel($this->admin)->patchJson(self::API."/admin/reports/$id/status", ['status' => 'resolved', 'reason' => 'Reviewed'])->assertOk();
        $this->patchJson(self::API."/admin/reports/$id/status", ['status' => 'dismissed', 'reason' => 'Already closed'])->assertConflict();
        $this->assertSame('published', $listing->refresh()->publication_status->value);
        $listing->delete();
        $this->actingAs($reporter)->getJson("$url/$id")->assertOk();
        $this->postJson($url, $payload)->assertNotFound();
        $this->assertDatabaseCount('trust_audit_entries', 1);
    }

    public function test_outbox_queue_ownership_and_redacted_payloads(): void
    {
        Notification::fake();
        $listing = $this->listing();
        $reporter = User::factory()->create();
        $this->actingAs($reporter)->postJson(self::API.'/me/reports', ['listing_id' => $listing->id, 'reason' => 'fraud', 'description' => 'secret details'])->assertCreated();
        $id = DB::table('listing_reports')->value('id');
        $this->actingAsPanel($this->admin)->patchJson(self::API."/admin/reports/$id/status", ['status' => 'dismissed', 'reason' => 'secret resolution'])->assertOk();
        DB::beginTransaction();
        RecordMarketplaceNotification::record('report', 999, 'dismissed');
        DB::rollBack();
        $outbox = app(QueueMarketplaceNotifications::class);
        $outbox->enqueue();
        $outbox->enqueue();
        $this->assertDatabaseCount('jobs', 1);
        $event = DB::table('marketplace_notification_events')->sole();
        app()->call([new DeliverMarketplaceEvent($event->id), 'handle']);
        app()->call([new DeliverMarketplaceEvent($event->id), 'handle']);
        $this->assertDatabaseCount('marketplace_notifications', 1);
        $this->assertDatabaseCount('jobs', 2);
        $notification = DB::table('marketplace_notifications')->sole();
        $this->assertSame($reporter->id, $notification->user_id);
        $job = new SendMarketplaceEmail($notification->id);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        Notification::assertSentToTimes($reporter, MarketplaceUpdate::class, 1);

        $url = self::API.'/me/notifications';
        $this->actingAs($this->actor)->patchJson("$url/$notification->id/read")->assertNotFound();
        $this->actingAs($reporter)->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.0.type', 'report')->assertDontSee('secret')->assertJsonMissingPath('data.0.subject_id');
        $this->getJson($url.'/unread-count')->assertJsonPath('data.unread_count', 1);
        $this->patchJson("$url/$notification->id/read")->assertNoContent();
        $this->postJson("$url/read-all")->assertNoContent();
        $this->getJson($url.'/unread-count')->assertJsonPath('data.unread_count', 0);
        foreach (DB::table('jobs')->pluck('payload') as $payload) {
            $this->assertStringNotContainsString('secret', $payload);
        }
    }

    public function test_contact_notifications_recheck_explicit_assignment_and_failed_email_is_retryable(): void
    {
        $org = Organization::create(['created_by' => $this->actor->id, 'organization_type' => 'company', 'name_ar' => 'Test', 'slug' => 'contact-org', 'status' => 'active']);
        $org->memberships()->create(['user_id' => $this->actor->id, 'membership_status' => 'active'])->assignRole(AuthorizationRole::CompanyAdmin);
        $employee = User::factory()->create();
        $member = $org->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $member->assignRole(AuthorizationRole::CompanyEmployee);
        $member->givePermissionTo(AuthorizationPermission::ManageAssignedContactRequests);
        $listing = $this->listing($org);
        DB::table('listing_assignments')->insert(['listing_id' => $listing->id, 'organization_id' => $org->id,
            'organization_member_id' => $member->id, 'assigned_by' => $this->actor->id, 'assigned_at' => now()]);
        $seeker = User::factory()->create();
        $seeker->assignRole(AuthorizationRole::PropertySeeker);
        $id = $this->actingAs($seeker)->postJson(self::API.'/me/contact-requests', [
            'listing_id' => $listing->id, 'message' => 'Private details for advertiser', 'contact_method' => 'email', 'share_contact' => true,
        ])->assertCreated()->json('data.id');
        $member->update(['membership_status' => 'suspended']);
        $event = DB::table('marketplace_notification_events')->where('transition', 'created')->sole();
        app()->call([new DeliverMarketplaceEvent($event->id), 'handle']);
        $notice = DB::table('marketplace_notifications')->sole();
        $this->assertSame($this->actor->id, $notice->user_id);
        Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('provider includes private transport details'));
        $job = new SendMarketplaceEmail($notice->id);
        try {
            app()->call([$job, 'handle']);
            $this->fail('Expected sanitized mail error.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Marketplace email delivery failed.', $exception->getMessage());
        }
        $this->assertDatabaseHas('marketplace_notifications', ['id' => $notice->id, 'emailed_at' => null]);
        $this->assertDatabaseHas('contact_requests', ['id' => $id, 'status' => 'new']);
        $fake = Notification::fake();
        app()->call([$job, 'handle']);
        $fake->assertSentTo($this->actor, MarketplaceUpdate::class);
    }

    public function test_contact_submission_and_decisions_notify_both_parties_with_safe_destinations(): void
    {
        $listing = $this->listing();
        $listing->forceFill(['contact_whatsapp' => '+963 999 123 456'])->save();
        $seeker = User::factory()->create();
        $seeker->assignRole(AuthorizationRole::PropertySeeker);
        $payload = ['listing_id' => $listing->id, 'message' => 'Please share more details.', 'contact_method' => 'email', 'share_contact' => true];

        $id = $this->actingAs($seeker)->postJson(self::API.'/me/contact-requests', $payload)
            ->assertCreated()->assertJsonPath('data.decision', 'pending')->json('data.id');
        $events = DB::table('marketplace_notification_events')->where('subject_id', $id)->orderBy('id')->get();
        $this->assertSame(['created', 'sent'], $events->pluck('transition')->all());
        foreach ($events as $event) {
            app()->call([new DeliverMarketplaceEvent($event->id), 'handle']);
        }

        $this->actingAs($seeker)->getJson(self::API.'/me/notifications')->assertOk()
            ->assertJsonPath('data.0.transition', 'sent')
            ->assertJsonPath('data.0.contact_request_id', $id)
            ->assertJsonPath('data.0.authorized_destination', 'seeker_contact_request')
            ->assertJsonPath('data.0.listing_title', $listing->title)
            ->assertJsonMissingPath('data.0.shared_contact');
        $this->actingAs($this->actor)->getJson(self::API.'/me/notifications')->assertOk()
            ->assertJsonPath('data.0.transition', 'created')
            ->assertJsonPath('data.0.contact_request_id', $id)
            ->assertJsonPath('data.0.authorized_destination', 'advertiser_contact_request')
            ->assertJsonPath('data.0.listing_title', $listing->title)
            ->assertJsonMissingPath('data.0.shared_contact');

        $this->actingAs($this->actor)->postJson(self::API."/advertiser/contact-requests/$id/decision", ['decision' => 'approved', 'consent' => true])->assertOk();
        $approvalEvents = DB::table('marketplace_notification_events')->where('subject_id', $id)->where('id', '>', $events->last()->id)->orderBy('id')->get();
        $this->assertSame(['approved', 'approved_confirmed'], $approvalEvents->pluck('transition')->all());
        foreach ($approvalEvents as $event) {
            app()->call([new DeliverMarketplaceEvent($event->id), 'handle']);
        }
        $this->actingAs($seeker)->getJson(self::API.'/me/notifications')->assertJsonPath('data.0.transition', 'approved');
        $this->actingAs($this->actor)->getJson(self::API.'/me/notifications')->assertJsonPath('data.0.transition', 'approved_confirmed');

        $this->actingAs($this->actor)->patchJson(self::API."/advertiser/contact-requests/$id/status", ['status' => 'closed'])->assertOk();
        $this->actingAs($seeker)->postJson(self::API.'/me/contact-requests', $payload)->assertCreated();
        $secondId = (int) DB::table('contact_requests')->where('seeker_id', $seeker->id)->latest('id')->value('id');
        $this->actingAs($this->actor)->postJson(self::API."/advertiser/contact-requests/$secondId/decision", ['decision' => 'rejected'])->assertOk();
        $rejectionEvents = DB::table('marketplace_notification_events')->where('subject_id', $secondId)->whereIn('transition', ['rejected', 'rejected_confirmed'])->orderBy('id')->get();
        $this->assertSame(['rejected', 'rejected_confirmed'], $rejectionEvents->pluck('transition')->all());
        foreach ($rejectionEvents as $event) {
            app()->call([new DeliverMarketplaceEvent($event->id), 'handle']);
        }
        $this->actingAs($seeker)->getJson(self::API.'/me/notifications')->assertJsonPath('data.0.transition', 'rejected');
        $this->actingAs($this->actor)->getJson(self::API.'/me/notifications')->assertJsonPath('data.0.transition', 'rejected_confirmed');
    }

    public function test_reminders_are_window_bound_and_expiration_is_once(): void
    {
        $listing = $this->listing();
        $outbox = app(QueueMarketplaceNotifications::class);
        $start = $listing->published_at;
        $this->travelTo($start->copy()->addHours(239));
        $outbox->reminders();
        $this->assertDatabaseCount('marketplace_notification_events', 0);
        $this->travelTo($start->copy()->addHours(240));
        $outbox->reminders();
        $outbox->reminders();
        $early = DB::table('marketplace_notification_events')->sole();
        $this->assertSame('early', $early->transition);
        $this->travelTo($start->copy()->addHours(336));
        $outbox->reminders();
        app()->call([new DeliverMarketplaceEvent($early->id), 'handle']);
        $this->assertDatabaseCount('marketplace_notifications', 0);
        $late = DB::table('marketplace_notification_events')->where('transition', 'late')->sole();
        app()->call([new DeliverMarketplaceEvent($late->id), 'handle']);
        $this->assertDatabaseCount('marketplace_notifications', 1);
        $this->travelTo($start->copy()->addHours(360));
        $outbox->reminders();
        $action = app(ManageListing::class);
        $action->expire($listing->id, Carbon::now('UTC'));
        $action->expire($listing->id, Carbon::now('UTC'));
        $this->assertDatabaseCount('marketplace_notification_events', 3);
        $this->assertDatabaseHas('marketplace_notification_events', ['type' => 'listing', 'transition' => 'expired']);
        $renewal = $action->requestRenewal($this->actor, $listing);
        $action->moderateRenewal($this->admin, $renewal, true, 'Renewed');
        $this->travelTo($listing->refresh()->published_at->addHours(240));
        $outbox->reminders();
        $outbox->reminders();
        $this->assertDatabaseHas('marketplace_notification_events', ['type' => 'listing_renewal', 'transition' => 'approved']);
        $this->assertSame(2, DB::table('marketplace_notification_events')->where('type', 'listing_reminder')->where('transition', 'early')->count());
        $listing->forceFill(['publication_status' => 'suspended'])->save();
        $this->travelTo($listing->published_at->addHours(336));
        $outbox->reminders();
        $this->assertSame(1, DB::table('marketplace_notification_events')->where('type', 'listing_reminder')->where('transition', 'late')->count());
    }

    private function listing(?Organization $organization = null, ?User $actor = null): Listing
    {
        $actor ??= $this->actor;
        $actor->assignRole(AuthorizationRole::PropertyOwner);
        $property = Property::factory()->for($actor, 'owner')->create(['owner_user_id' => $organization ? null : $actor->id, 'organization_id' => $organization?->id, 'availability_status' => 'available']);
        $published = now('UTC');

        return Listing::query()->forceCreate([
            'property_id' => $property->id, 'created_by' => $actor->id, 'organization_id' => $organization?->id, 'title' => 'Reviewed home', 'description' => 'Reviewed',
            'slug' => fake()->uuid(), 'purpose' => 'sale', 'price' => '1000.00', 'advertiser_relationship' => 'owner',
            'currency_id' => Currency::firstOrFail()->id, 'publication_status' => 'published', 'approved_by' => $this->admin->id,
            'published_at' => $published, 'approved_at' => $published, 'expires_at' => $published->copy()->addHours(360),
        ]);
    }
}
