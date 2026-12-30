<?php

namespace Database\Seeders;

use App\Actions\ManageContactRequest;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Location;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PreviewDemoSeeder extends Seeder
{
    private string $password;

    private string $mediaBytes;

    public function run(): void
    {
        $this->password = (string) env('PREVIEW_DEMO_PASSWORD');
        abort_if($this->password === '', 1, 'PREVIEW_DEMO_PASSWORD is required for the preview seeder.');

        $this->mediaBytes = $this->loadMediaBytes();

        DB::transaction(function (): void {
            $reviewer = $this->user('preview.reviewer@example.test', 'Preview', 'Reviewer', 'website_admin', 'website_admin');
            $seeker = $this->user('seeker@example.test', 'ليان', 'باحث', 'seeker', 'property_seeker');
            $owner = $this->user('owner@example.test', 'سامر', 'مالك', 'owner', 'property_owner');
            $admin = $this->user('company.admin@example.test', 'نور', 'مدير الشركة', 'company', null);
            $employee = $this->user('company.employee@example.test', 'رامي', 'موظف الشركة', 'employee', null);

            $country = Location::query()->where('code', 'sy')->firstOrFail()->country;
            $district = Location::query()->where('code', 'sy-damascus-mezzeh')->firstOrFail();
            // This synthetic fixture is explicitly approved for public map review.
            $district->forceFill(['requires_client_confirmation' => false])->save();
            $type = PropertyType::query()->where('code', 'apartment')->firstOrFail();
            $currency = Currency::query()->where('code', 'USD')->firstOrFail();

            $organization = Organization::query()->updateOrCreate(
                ['slug' => 'demo-damascus-properties'],
                [
                    'created_by' => $admin->id,
                    'organization_type' => 'company',
                    'name_ar' => 'شركة دمشق العقارية التجريبية',
                    'name_en' => 'Damascus Properties Demo',
                    'status' => 'active',
                    'verification_status' => 'verified',
                    'email' => $admin->email,
                    'phone' => '+963110000000',
                    'whatsapp' => '+963933000000',
                    'location_id' => $district->id,
                ],
            );

            $adminMember = $this->membership($organization, $admin, AuthorizationRole::CompanyAdmin);
            $employeeMember = $this->membership($organization, $employee, AuthorizationRole::CompanyEmployee);
            $employeeMember->givePermissionTo(AuthorizationPermission::ManageAssignedContactRequests);

            $personalListing = $this->listing(
                owner: $owner,
                reviewer: $reviewer,
                type: $type,
                currency: $currency,
                location: $district,
                id: '10000000-0000-4000-8000-000000000001',
                slug: 'demo-mezzeh-family-apartment',
                title: 'شقة عائلية مشرقة في المزة',
                titleEn: 'Bright family apartment in Mezzeh',
                description: 'شقة تجريبية واسعة بالقرب من الخدمات الأساسية مع موقع عام تقريبي لحماية الخصوصية.',
                price: '125000.00',
                phone: '+963933111111',
                organization: null,
                relationship: 'owner',
            );

            $organizationListing = $this->listing(
                owner: $admin,
                reviewer: $reviewer,
                type: $type,
                currency: $currency,
                location: $district,
                id: '10000000-0000-4000-8000-000000000002',
                slug: 'demo-modern-home-damascus-properties',
                title: 'منزل حديث بإدارة شركة دمشق العقارية',
                titleEn: 'Modern home by Damascus Properties',
                description: 'إعلان تجريبي تابع لمؤسسة موثقة، مع صلاحيات موظف مرتبطة بالتعيين الحالي.',
                price: '185000.00',
                phone: '+963933222222',
                organization: $organization,
                relationship: 'company',
            );

            $cleanListing = $this->listing(
                owner: $owner,
                reviewer: $reviewer,
                type: $type,
                currency: $currency,
                location: $district,
                id: '10000000-0000-4000-8000-000000000003',
                slug: 'demo-investment-apartment',
                title: 'شقة استثمارية جاهزة للمعاينة',
                titleEn: 'Investment apartment ready for viewing',
                description: 'إعلان تجريبي إضافي مخصص لتجربة إرسال طلب تواصل جديد من حساب الباحث.',
                price: '98000.00',
                phone: '+963933333333',
                organization: null,
                relationship: 'owner',
            );

            $this->assign($organizationListing, $organization, $employeeMember, $admin);
            $this->contact($seeker, $personalListing, 'أرغب بمعرفة تفاصيل المعاينة والتوقيت المناسب.');
            $this->contact($seeker, $organizationListing, 'هل يمكن ترتيب موعد لمشاهدة العقار؟');

            $seeker->profile()->updateOrCreate([], [
                'country_id' => $country->id,
                'residence_location_id' => $district->id,
                'preferred_currency_id' => $currency->id,
                'preferred_language' => 'ar',
                'onboarding_completed_at' => now(),
            ]);
            $owner->profile()->updateOrCreate([], ['preferred_language' => 'ar']);
            $admin->profile()->updateOrCreate([], ['preferred_language' => 'en']);
            $employee->profile()->updateOrCreate([], ['preferred_language' => 'ar']);

            $this->command?->info('Preview demo accounts and listings seeded.');
            $this->command?->line('Demo emails: seeker@example.test, owner@example.test, company.admin@example.test, company.employee@example.test');
            $this->command?->line('Demo password is supplied through PREVIEW_DEMO_PASSWORD and is not stored in source.');
        });
    }

    private function user(string $email, string $firstName, string $lastName, string $category, ?string $role): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'name' => trim($firstName.' '.$lastName),
            'status' => User::ACTIVE,
            'email_verified_at' => now(),
            'account_category' => $category,
            'registration_intent' => in_array($category, ['seeker', 'owner'], true)
                ? $category
                : ($category === 'employee' || $category === 'company' ? 'company' : null),
            'password' => Hash::make($this->password),
        ])->save();

        if ($role !== null) {
            $user->syncRoles([$role]);
        }

        return $user->refresh();
    }

    private function membership(Organization $organization, User $user, AuthorizationRole $role): OrganizationMember
    {
        $membership = $organization->memberships()->updateOrCreate(
            ['user_id' => $user->id],
            ['membership_status' => OrganizationMember::ACTIVE, 'job_title' => $role === AuthorizationRole::CompanyAdmin ? 'Administrator' : 'Property specialist', 'joined_at' => now()],
        );
        $membership->syncRoles([$role->value]);

        return $membership->refresh();
    }

    private function listing(
        User $owner, User $reviewer, PropertyType $type, Currency $currency, Location $location,
        string $id, string $slug, string $title, string $titleEn, string $description, string $price,
        string $phone, ?Organization $organization, string $relationship,
    ): Listing {
        $property = Property::query()->updateOrCreate(['id' => $id], [
            'created_by' => $owner->id,
            'owner_user_id' => $organization === null ? $owner->id : null,
            'organization_id' => $organization?->id,
            'property_type_id' => $type->id,
            'location_id' => $location->id,
            'total_area' => 145,
            'net_area' => 126,
            'private_address' => 'Preview address, Damascus',
            'private_latitude' => 33.497100,
            'private_longitude' => 36.284200,
            'location_visibility' => 'approximate',
            'availability_status' => 'available',
            'legacy_company_unmapped' => false,
            'title' => $title,
            'description' => $description,
            'price' => $price,
            'area' => 145,
            'type' => 'sale',
            'location' => ['type' => 'Point', 'coordinates' => [36.2842, 33.4971]],
            'status' => 'published',
        ]);

        $published = now('UTC');
        $listing = Listing::query()->updateOrCreate(['slug' => $slug], [
            'property_id' => $property->id,
            'created_by' => $owner->id,
            'organization_id' => $organization?->id,
            'title' => $title,
            'description' => $description.' '.$titleEn,
            'purpose' => 'sale',
            'advertiser_relationship' => $relationship,
            'price' => $price,
            'currency_id' => $currency->id,
            'is_negotiable' => true,
            'contact_phone' => $phone,
            'contact_whatsapp' => $phone,
            'publication_status' => 'published',
            'submitted_at' => $published,
            'approved_at' => $published,
            'approved_by' => $reviewer->id,
            'published_at' => $published,
            'expires_at' => $published->copy()->addHours(360),
        ]);

        DB::table('listing_status_history')->updateOrInsert(
            ['listing_id' => $listing->id, 'new_status' => 'published'],
            ['old_status' => 'pending_review', 'reason' => 'Preview fixture approved', 'changed_by' => $reviewer->id, 'changed_at' => $published],
        );
        DB::table('listing_reviews')->updateOrInsert(
            ['listing_id' => $listing->id],
            ['reviewer_id' => $reviewer->id, 'decision' => 'approved', 'reason' => 'Preview fixture approved', 'reviewed_at' => $published],
        );

        $this->media($property, $owner, $listing);

        return $listing->refresh();
    }

    private function media(Property $property, User $uploader, Listing $listing): void
    {
        $mediaId = match ($property->id) {
            '10000000-0000-4000-8000-000000000001' => '20000000-0000-4000-8000-000000000001',
            '10000000-0000-4000-8000-000000000002' => '20000000-0000-4000-8000-000000000002',
            default => '20000000-0000-4000-8000-000000000003',
        };
        $path = 'preview/'.$property->id.'.webp';
        Storage::disk('public')->put($path, $this->mediaBytes);
        Media::query()->updateOrCreate(['id' => $mediaId], [
            'property_id' => $property->id,
            'url' => '/'.$path,
            'type' => 'image',
            'storage_disk' => 'public',
            'storage_path' => $path,
            'thumbnail_path' => $path,
            'original_filename' => 'preview-property.webp',
            'mime_type' => 'image/webp',
            'file_size' => strlen($this->mediaBytes),
            'width' => 1600,
            'height' => 1067,
            'alt_text' => 'Preview property image',
            'is_cover' => true,
            'sort_order' => 0,
            'uploaded_by' => $uploader->id,
            'removed_at' => null,
            'files_deleted_at' => null,
        ]);
        DB::table('listing_media')->updateOrInsert(
            ['listing_id' => $listing->id, 'media_id' => $mediaId],
            ['property_id' => $property->id, 'alt_text' => 'Preview property image', 'is_cover' => true, 'sort_order' => 0],
        );
    }

    private function assign(Listing $listing, Organization $organization, OrganizationMember $member, User $admin): void
    {
        DB::table('listing_assignments')->updateOrInsert(
            ['listing_id' => $listing->id, 'organization_member_id' => $member->id],
            ['organization_id' => $organization->id, 'assigned_by' => $admin->id, 'assigned_at' => now('UTC'), 'unassigned_at' => null],
        );
        DB::table('property_assignments')->updateOrInsert(
            ['property_id' => $listing->property_id, 'organization_member_id' => $member->id],
            ['organization_id' => $organization->id, 'assigned_by' => $admin->id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')],
        );
    }

    private function contact(User $seeker, Listing $listing, string $message): void
    {
        if (! DB::table('contact_requests')->where('listing_id', $listing->id)->where('seeker_id', $seeker->id)->exists()) {
            app(ManageContactRequest::class)->create($seeker, $listing->id, $message);
        }
    }

    private function loadMediaBytes(): string
    {
        $source = (string) env('PREVIEW_MEDIA_SOURCE');
        abort_if($source === '' || ! is_file($source), 1, 'PREVIEW_MEDIA_SOURCE must point to a JPEG demo image.');
        $image = imagecreatefromjpeg($source);
        abort_if($image === false, 1, 'Unable to load PREVIEW_MEDIA_SOURCE.');
        ob_start();
        imagewebp($image, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
