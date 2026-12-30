<?php

namespace Tests\Feature;

use App\Actions\ManageAccountStatus;
use App\Actions\ManageOrganization;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Filament\Pages\AdminLogin;
use App\Filament\Pages\ListListing;
use App\Filament\Pages\ListOrganizationApplication;
use App\Filament\Pages\ListPropertyAttribute;
use App\Filament\Pages\ListVerificationRequest;
use App\Filament\Pages\ViewUser;
use App\Filament\Resources\ListingResource;
use App\Filament\Resources\PropertyAttributeResource;
use App\Filament\Resources\PropertyResource;
use App\Filament\Resources\UserResource;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Property;
use App\Models\PropertyAttribute;
use App\Models\PropertyType;
use App\Models\User;
use App\Models\VerificationRequest;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $this->seed(AuthorizationSeeder::class);

        return User::factory()->create()->assignRole(AuthorizationRole::WebsiteAdmin);
    }

    private function panelSession(User $user): void
    {
        $this->actingAsPanel($user);
    }

    public function test_panel_requires_active_verified_admin_and_a_dedicated_login(): void
    {
        $admin = $this->admin();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
        $this->actingAs($admin, 'web')->get('/admin')->assertRedirect('/admin/login');
        $this->panelSession($admin);
        $this->get('/admin')->assertOk();
        $admin->forceFill(['status' => 'suspended'])->save();
        $this->get('/admin')->assertForbidden();
        $admin->forceFill(['status' => 'active', 'email_verified_at' => null])->save();
        $this->get('/admin')->assertForbidden();
        $other = User::factory()->create()->assignRole(AuthorizationRole::PropertyOwner);
        $this->panelSession($other);
        $this->get('/admin')->assertForbidden();
    }

    public function test_admin_login_creates_panel_session(): void
    {
        $admin = $this->admin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(AdminLogin::class)
            ->assertDontSee('wire:model="data.remember"', escape: false)
            ->set('data.email', $admin->email)->set('data.password', 'password')->set('data.remember', true)
            ->call('authenticate')->assertHasNoErrors();
        $this->assertSame($admin->id, session('admin.panel_user'));
        $this->assertSame(session()->getId(), session('admin.panel_session'));
        $this->assertSame($admin->getRememberToken(), $admin->fresh()->getRememberToken());
        $this->assertFalse(Cookie::hasQueued(auth('web')->getRecallerName()));
        $this->assertIsInt(session('admin.authenticated_at'));
    }

    public function test_panel_expires_at_the_idle_deadline_without_changing_marketplace_configuration(): void
    {
        $this->freezeSecond();
        $admin = $this->admin();
        $lifetime = config('session.lifetime');
        $this->panelSession($admin);

        $this->travel(30)->minutes();
        $this->get('/admin')->assertRedirect('/admin/login')->assertSessionHas('admin.session_expired');
        $this->assertGuest('web');
        $this->assertSame($lifetime, config('session.lifetime'));
    }

    public function test_panel_activity_never_extends_the_absolute_deadline(): void
    {
        $this->freezeSecond();
        $this->panelSession($this->admin());
        $start = now()->subDay()->addMinute()->getTimestamp();
        $this->withSession(['admin.authenticated_at' => $start]);
        $this->get('/admin')->assertOk()->assertSessionHas('admin.authenticated_at', $start);

        $this->travel(1)->minute();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_background_livewire_updates_do_not_renew_idle_time_and_expired_updates_are_rejected(): void
    {
        $this->freezeSecond();
        $this->panelSession($this->admin());
        $target = User::factory()->create();
        $activeAt = now()->getTimestamp();
        $response = $this->get(UserResource::getUrl('view', ['record' => $target]))->assertOk();
        preg_match_all('/wire:snapshot="([^"]+)"/', $response->getContent(), $matches);
        $snapshot = collect($matches[1])->map(fn ($value) => html_entity_decode($value, ENT_QUOTES))
            ->first(fn ($value) => str_contains(json_decode($value, true)['memo']['name'], 'ViewUser'));
        $this->assertNotNull($snapshot);
        $update = function (array $calls) use ($snapshot) {
            \Livewire\trigger('flush-state');

            return $this->postJson(Livewire::getUpdateUri(), [
                'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => $calls]],
            ], ['X-Livewire' => 'true']);
        };

        $this->travel(29)->minutes();
        $update([])->assertOk()->assertSessionHas('admin.last_activity_at', $activeAt);
        $this->travel(1)->minute();
        $update([['path' => '', 'method' => 'mountAction', 'params' => ['suspend']]])
            ->assertRedirect('/admin/login');
        $this->assertSame('active', $target->fresh()->status);
    }

    public function test_user_rows_open_detail_pages_with_the_same_state_aware_actions(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->panelSession($admin);
        $url = UserResource::getUrl('view', ['record' => $target]);
        $this->get(UserResource::getUrl())->assertOk()->assertSee($url)
            ->assertSee('fi-ac-icon-btn-action')->assertSee('x-tooltip', escape: false);
        $this->get($url)->assertOk();

        Livewire::test(ViewUser::class, ['record' => $target->getRouteKey()])
            ->assertActionVisible('suspend')
            ->assertActionHidden('activate')
            ->callAction('suspend', data: ['reason' => 'Reviewed account'])
            ->assertHasNoActionErrors()
            ->assertActionVisible('activate')
            ->assertActionHidden('suspend');
        $this->assertSame('suspended', $target->fresh()->status);
    }

    public function test_property_detail_uses_localized_typed_specifications_in_catalog_order(): void
    {
        config(['admin.locale' => 'ar']);
        $this->panelSession($this->admin());
        $this->seed(ReferenceDataSeeder::class);
        $type = PropertyType::whereCode('apartment')->firstOrFail();
        $property = Property::factory()->create(['property_type_id' => $type->id]);
        $electricity = PropertyAttribute::whereCode('electricity')->firstOrFail();
        $bathrooms = PropertyAttribute::whereCode('bathrooms')->firstOrFail();
        $finishing = PropertyAttribute::whereCode('finishing')->firstOrFail();
        $premium = $finishing->options()->where('code', 'premium')->firstOrFail();

        foreach ([
            [$bathrooms, ['value_integer' => 0]],
            [$finishing, ['attribute_option_id' => $premium->id]],
            [$electricity, ['value_boolean' => false]],
        ] as [$definition, $value]) {
            $property->attributeValues()->create([
                'property_type_id' => $type->id,
                'attribute_id' => $definition->id,
                'data_type' => $definition->data_type,
                ...$value,
            ]);
        }

        $this->get(PropertyResource::getUrl('view', ['record' => $property]))
            ->assertOk()->assertSee('المواصفات')->assertSee($type->name_ar)
            ->assertSeeTextInOrder([$electricity->name_ar, 'لا', $bathrooms->name_ar, '0', $finishing->name_ar, $premium->name_ar])
            ->assertDontSee('single_select');
    }

    public function test_platform_api_requires_a_current_panel_session_and_rechecks_revocation(): void
    {
        $admin = $this->admin();
        $this->withHeader('Origin', 'http://localhost');
        $this->actingAs($admin, 'web')->getJson('/api/v1/me')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        $this->panelSession($admin);
        $this->getJson('/api/v1/admin/audit-logs')->assertOk();
        $this->getJson('/api/v1/me')->assertForbidden();
        $admin->removeRole(AuthorizationRole::WebsiteAdmin);
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_admin_commands_preserve_marketplace_roles_and_the_last_administrator(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create()->assignRole(AuthorizationRole::PropertyOwner);
        $backup = User::factory()->create();

        $this->artisan('authorization:grant-website-admin', ['user' => $owner->id, '--confirm-email' => $owner->email])
            ->assertFailed();
        $this->assertTrue($owner->fresh()->hasRole(AuthorizationRole::PropertyOwner));
        $this->assertFalse($owner->fresh()->hasRole(AuthorizationRole::WebsiteAdmin));
        $this->artisan('authorization:revoke-website-admin', ['user' => $admin->id, '--confirm-email' => $admin->email])
            ->assertFailed();
        $this->artisan('authorization:grant-website-admin', ['user' => $backup->id, '--confirm-email' => $backup->email])
            ->assertSuccessful();
        $this->artisan('authorization:revoke-website-admin', ['user' => $admin->id, '--confirm-email' => $admin->email])
            ->assertSuccessful();
        $this->assertFalse($admin->fresh()->hasRole(AuthorizationRole::WebsiteAdmin));
        $this->assertTrue($backup->fresh()->hasRole(AuthorizationRole::WebsiteAdmin));
    }

    public function test_platform_api_denies_an_unenrolled_panel_session_when_mfa_is_required(): void
    {
        config(['admin.require_mfa' => true]);
        $this->withHeader('Origin', 'http://localhost');
        $this->panelSession($this->admin());
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
    }

    public function test_revoked_permission_blocks_direct_panel_and_sensitive_resource_urls(): void
    {
        $admin = $this->admin();
        $this->panelSession($admin);
        $this->get('/admin/verification-requests')->assertOk();
        $role = Role::findByName('website_admin', 'web');
        $role->revokePermissionTo(AuthorizationPermission::ReviewVerifications);
        $this->get('/admin/verification-requests')->assertForbidden();
        $this->get('/admin/attachments/verification/1/1')->assertForbidden();
        $role->revokePermissionTo(AuthorizationPermission::AccessAdminPanel);
        $this->get('/admin')->assertForbidden();
    }

    public function test_listing_panel_action_uses_domain_approval_and_never_renders_private_contacts(): void
    {
        $admin = $this->admin();
        $this->seed(ReferenceDataSeeder::class);
        $owner = User::factory()->create()->assignRole(AuthorizationRole::PropertyOwner);
        $property = Property::factory()->for($owner, 'owner')->create(['owner_user_id' => $owner->id, 'availability_status' => 'available']);
        $listing = Listing::query()->forceCreate([
            'property_id' => $property->id, 'created_by' => $owner->id, 'title' => 'Pending review', 'description' => 'Review description',
            'slug' => 'pending-review', 'purpose' => 'sale', 'advertiser_relationship' => 'owner', 'price' => '100',
            'currency_id' => Currency::firstOrFail()->id, 'publication_status' => 'pending_review', 'contact_phone' => 'secret-contact-value',
        ]);
        $this->panelSession($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(ListingResource::getUrl())->assertOk()->assertDontSee('secret-contact-value');
        Livewire::test(ListListing::class)->callTableAction('approve', $listing, data: ['reason' => 'Reviewed in the panel'])
            ->assertHasNoTableActionErrors();
        $listing->refresh();
        $this->assertSame('published', $listing->publication_status->value);
        $this->assertTrue($listing->published_at->addHours(360)->equalTo($listing->expires_at));
        $this->assertDatabaseHas('listing_reviews', ['listing_id' => $listing->id, 'decision' => 'approved']);
        $this->assertDatabaseHas('marketplace_notification_events', ['type' => 'listing', 'subject_id' => $listing->id, 'transition' => 'approved']);
    }

    public function test_application_approval_keeps_document_verification_separate(): void
    {
        $admin = $this->admin();
        $applicant = User::factory()->create(['registration_intent' => 'company', 'account_category' => 'company']);
        $application = app(ManageOrganization::class)->apply($applicant, [
            'name_en' => 'Panel test agency', 'name_ar' => 'Panel test agency', 'organization_type' => 'agency',
        ]);
        $this->panelSession($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListOrganizationApplication::class)->callTableAction('approve', $application)
            ->assertHasNoTableActionErrors();
        $this->assertSame('active', $application->refresh()->status);
        $this->assertSame('unverified', $application->verification_status);
        $this->assertDatabaseHas('marketplace_notification_events', [
            'type' => 'organization_application', 'subject_id' => $application->id, 'transition' => 'approved',
        ]);
    }

    public function test_panel_attachment_requires_current_review_permission_and_never_displays_path(): void
    {
        $admin = $this->admin();
        $submitter = User::factory()->create();
        $verification = VerificationRequest::query()->forceCreate([
            'submitter_id' => $submitter->id, 'user_id' => $submitter->id, 'status' => 'pending_review',
        ]);
        $disk = Storage::fake('verification-documents');
        $disk->put('requests/private-snapshot-marker', 'test fixture');
        $file = $verification->documents()->create(['path' => 'requests/private-snapshot-marker', 'mime' => 'application/pdf', 'size' => 12]);
        $this->panelSession($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListVerificationRequest::class)->mountTableAction('view', $verification)
            ->assertDontSee('private-snapshot-marker');
        $url = route('panel.verification-document', [$verification->id, $file->id]);
        $this->get($url)->assertOk()->assertDownload('verification-document.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');

        Role::findByName('website_admin', 'web')->revokePermissionTo(AuthorizationPermission::ReviewVerifications);
        $this->get($url)->assertForbidden();
    }

    public function test_catalog_actions_only_persist_allowed_labels(): void
    {
        $admin = $this->admin();
        $this->seed(ReferenceDataSeeder::class);
        $type = PropertyAttribute::query()->firstOrFail();
        $original = $type->data_type;
        $this->panelSession($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListPropertyAttribute::class)
            ->callTableAction('editLabels', $type, data: ['name_ar' => 'Updated', 'name_en' => 'Updated', 'data_type' => 'date'])
            ->assertHasNoTableActionErrors();
        $this->assertSame($original, $type->refresh()->data_type);
        $this->assertSame('Updated', $type->name_en);
        $this->assertDatabaseHas('catalog_admin_history', ['actor_id' => $admin->id, 'catalog' => 'attributes', 'action' => 'labels_updated']);
        $this->assertFalse(PropertyAttributeResource::canDelete($type));
    }

    public function test_account_status_cannot_suspend_another_admin_or_self(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create()->assignRole(AuthorizationRole::WebsiteAdmin);
        $target = User::factory()->create();
        $action = app(ManageAccountStatus::class);
        foreach ([$admin, $other] as $protected) {
            try {
                $action->execute($admin, $protected, 'suspended', 'Review reason');
                $this->fail('A website administrator was suspendable.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $action->execute($admin, $target, 'suspended', 'Policy reason');
        $this->assertSame('suspended', $target->fresh()->status);
        $this->assertSame(1, DB::table('account_status_history')->count());
    }
}
