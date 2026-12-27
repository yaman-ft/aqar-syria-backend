<?php

namespace Tests\Feature;

use App\Actions\ManageVerification;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Filament\DashboardMetrics;
use App\Filament\Pages\ListVerificationRequest;
use App\Filament\Pages\ViewVerificationRequest;
use App\Filament\Resources\VerificationRequestResource;
use App\Filament\Widgets\MarketplaceChart;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Location;
use App\Models\Property;
use App\Models\User;
use App\Models\VerificationRequest;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VerificationDashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_submitted_request_is_visible_to_the_panel_and_pending_dashboard_queue(): void
    {
        config(['admin.locale' => 'ar']);
        $this->seed(AuthorizationSeeder::class);
        Storage::fake('verification-documents');
        $applicant = User::factory()->create(['first_name' => 'VerificationApplicant']);
        $pdf = "%PDF-1.4\nxref\n0 1\n0000000000 65535 f \ntrailer\n<< /Size 1 >>\nstartxref\n9\n%%EOF";
        $id = $this->actingAs($applicant)->withHeader('Origin', 'http://localhost')
            ->postJson('/api/v1/me/verifications', ['documents' => [UploadedFile::fake()->createWithContent('fixture.pdf', $pdf)]])
            ->assertCreated()->assertJsonPath('data.status', 'pending_review')->json('data.id');
        $this->assertDatabaseHas('verification_requests', ['id' => $id, 'submitter_id' => $applicant->id]);

        $admin = User::factory()->create()->assignRole(AuthorizationRole::WebsiteAdmin);
        $this->actingAsPanel($admin)->get('/admin/verification-requests')->assertOk()->assertSee('dir="rtl"', false);
        $record = VerificationRequest::findOrFail($id);
        $this->assertSame('1', VerificationRequestResource::getNavigationBadge());
        Livewire::test(ListVerificationRequest::class)->assertCanSeeTableRecords([$record]);
        $this->get('/admin')->assertOk()->assertSee(VerificationRequestResource::pendingUrl())
            ->assertDontSee('VerificationApplicant')->assertDontSee('fixture.pdf');
        $document = $record->documents()->sole();
        $this->get(route('panel.verification-document', [$record, $document]))->assertDownload('verification-document.pdf');
        $this->get('/admin/verification-requests/'.$id)->assertOk()->assertSee(route('panel.verification-document', [$record, $document]));

        Livewire::test(ViewVerificationRequest::class, ['record' => $id])
            ->callAction('reject', data: ['reason' => '   '])->assertHasActionErrors(['reason']);
        Livewire::test(ViewVerificationRequest::class, ['record' => $id])
            ->callAction('reject', data: ['reason' => 'Please provide a legible document'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('verification_requests', ['id' => $id, 'status' => 'rejected', 'reviewer_id' => $admin->id]);
        $this->assertDatabaseHas('trust_audit_entries', ['subject_id' => $id, 'to_status' => 'rejected']);
        $this->assertDatabaseHas('marketplace_notification_events', ['subject_id' => $id, 'type' => 'verification', 'transition' => 'rejected']);
        $this->get('/admin')->assertOk();
        $this->assertSame('0', VerificationRequestResource::getNavigationBadge());
        Livewire::test(ListVerificationRequest::class)->assertCanNotSeeTableRecords([$record])
            ->filterTable('status', 'rejected')->assertCanSeeTableRecords([$record]);

        Role::findByName('website_admin', 'web')->revokePermissionTo(AuthorizationPermission::ReviewVerifications);
        $this->assertNull(VerificationRequestResource::getNavigationBadge());
        $this->get('/admin/verification-requests/'.$id)->assertForbidden();
        $this->get(route('panel.verification-document', [$record, $document]))->assertForbidden();
        $this->get('/admin')->assertOk()->assertDontSee(VerificationRequestResource::pendingUrl());
        $this->assertSame('en', app()->getLocale());
    }

    public function test_dashboard_counts_effective_expiration_and_canonical_governorates(): void
    {
        $this->freezeTime();
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class, ReferenceDataSeeder::class]);
        $country = Country::where('code', 'SY')->sole();
        $locations = $this->getJson("/api/v1/locations?country_id={$country->id}&type=governorate")
            ->assertOk()->assertJsonCount(14, 'data')->json('data');
        $this->assertCount(14, array_unique(array_column($locations, 'name_ar')));
        $this->assertCount(14, array_unique(array_column($locations, 'name_en')));
        $this->assertCount(1, array_unique(array_column($locations, 'parent_id')));

        $district = Location::where('code', 'sy-damascus-mezzeh')->sole();
        $admin = User::factory()->create()->assignRole(AuthorizationRole::WebsiteAdmin);
        $owner = User::factory()->create()->assignRole(AuthorizationRole::PropertyOwner);
        $property = Property::factory()->for($owner, 'owner')->create(['location_id' => $district->id]);
        $published = now()->subHours(360);
        Listing::query()->forceCreate([
            'property_id' => $property->id, 'created_by' => $owner->id, 'title' => 'Expired',
            'description' => 'Published until now', 'slug' => 'expired-dashboard', 'purpose' => 'sale',
            'advertiser_relationship' => 'owner', 'price' => '100', 'currency_id' => Currency::firstOrFail()->id,
            'publication_status' => 'published', 'published_at' => $published, 'expires_at' => now(),
            'approved_by' => $admin->id, 'approved_at' => $published,
        ]);
        $this->assertSame(1, (int) DashboardMetrics::listingStatuses()->get('expired'));
        $this->assertSame(0, Listing::publiclyVisible()->count());
        $governorate = DashboardMetrics::propertiesByGovernorate()->sole();
        $this->assertSame($district->parent->parent_id, $governorate->id);
        $this->assertSame(1, (int) $governorate->total);
        $series = DashboardMetrics::series(User::query(), 'created_at', '7');
        $this->assertCount(7, $series);
        $this->assertSame(0, reset($series));
        $this->assertSame(2, end($series));
        $this->actingAsPanel($admin)->get('/admin')->assertOk();
        Livewire::withoutLazyLoading()->test(MarketplaceChart::class, ['metric' => 'governorates'])->assertOk();
    }

    public function test_approval_and_notification_event_roll_back_together(): void
    {
        $this->seed(AuthorizationSeeder::class);
        $admin = User::factory()->create()->assignRole(AuthorizationRole::WebsiteAdmin);
        $applicant = User::factory()->create();
        $record = VerificationRequest::query()->forceCreate([
            'submitter_id' => $applicant->id,
            'user_id' => $applicant->id,
            'status' => 'pending_review',
        ]);
        DB::beginTransaction();
        try {
            $approved = app(ManageVerification::class)->review($admin, $record->id, 'approve', null);
            $this->assertSame('verified', $approved->status);
            $this->assertDatabaseHas('marketplace_notification_events', [
                'subject_id' => $record->id, 'type' => 'verification', 'transition' => 'verified',
            ]);
        } finally {
            DB::rollBack();
        }

        $this->assertSame('pending_review', $record->refresh()->status);
        $this->assertDatabaseCount('marketplace_notification_events', 0);
        $this->assertDatabaseCount('trust_audit_entries', 0);
    }
}
