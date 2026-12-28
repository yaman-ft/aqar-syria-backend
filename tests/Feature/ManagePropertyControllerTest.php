<?php

namespace Tests\Feature;

use App\Actions\ManageListing;
use App\Enums\AuthorizationPermission;
use App\Enums\AuthorizationRole;
use App\Enums\ListingStatus;
use App\Models\Amenity;
use App\Models\Currency;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyAttribute;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagePropertyControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PATH = '/api/v1/advertiser/properties';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Origin', 'http://localhost:4200');
    }

    public function test_owner_can_create_read_patch_and_soft_delete_a_physical_property(): void
    {
        $owner = $this->owner();
        $payload = $this->payload();
        $payload['amenity_ids'] = [Amenity::query()->active()->firstOrFail()->id];
        $this->actingAs($owner, 'web');

        $this->postJson(self::PATH, array_replace($payload, [
            'private_latitude' => 36.2021, 'private_longitude' => 37.1343,
        ]))->assertUnprocessable()->assertJsonValidationErrors('private_latitude');

        $id = $this->postJson(self::PATH, $payload)->assertCreated()
            ->assertJsonPath('data.created_by', $owner->id)
            ->assertJsonPath('data.owner_user_id', $owner->id)
            ->assertJsonPath('data.attributes.0.value', 3)
            ->assertJsonPath('data.amenity_ids', $payload['amenity_ids'])
            ->json('data.id');
        $path = self::PATH.'/'.$id;

        $this->getJson(self::PATH)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson($path)->assertOk()->assertJsonPath('data.private_address', 'Exact apartment address')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/properties/'.$id)->assertNotFound();
        $this->patchJson($path, ['total_area' => 80])->assertUnprocessable()->assertJsonValidationErrors('net_area');
        $this->patchJson($path, ['availability_status' => 'rented', 'amenity_ids' => []])->assertOk()
            ->assertJsonPath('data.attributes.0.value', 3)->assertJsonPath('data.amenity_ids', []);
        $this->assertDatabaseHas('properties', ['id' => $id, 'title' => null, 'type' => null, 'availability_status' => 'rented']);

        $this->deleteJson($path)->assertNoContent();
        $this->getJson($path)->assertNotFound();
        $this->assertSoftDeleted('properties', ['id' => $id]);
    }

    public function test_guest_seeker_unverified_owner_and_another_owner_cannot_manage_the_property(): void
    {
        $owner = $this->owner();
        $property = Property::factory()->for($owner, 'owner')->create();
        $path = self::PATH.'/'.$property->id;

        $this->getJson($path)->assertUnauthorized();

        $seeker = User::factory()->create();
        $seeker->assignRole(AuthorizationRole::PropertySeeker);
        $this->actingAs($seeker, 'web')->postJson(self::PATH, $this->payload())->assertForbidden();

        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole(AuthorizationRole::PropertyOwner);
        $this->actingAs($unverified, 'web')->getJson(self::PATH)->assertForbidden();

        $this->actingAs($this->owner(), 'web')->patchJson($path, ['total_area' => 'invalid'])->assertNotFound();
        $this->actingAs($owner, 'web')->postJson(self::PATH, $this->payload() + ['owner_user_id' => $seeker->id])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_user_id');
    }

    public function test_attributes_require_matching_definitions_value_shapes_and_option_owners(): void
    {
        $this->actingAs($this->owner(), 'web');
        $payload = $this->payload();
        $type = PropertyType::findOrFail($payload['property_type_id']);
        $single = $this->attribute('single-test', 'single_select');
        $multi = $this->attribute('multi-test', 'multi_select');
        $type->attributes()->attach([$single->id, $multi->id]);
        $singleOption = $this->option($single, 'single');
        $firstMulti = $this->option($multi, 'first');
        $secondMulti = $this->option($multi, 'second');
        $unrelated = $this->attribute('unrelated-test', 'boolean');
        $room = $type->attributes()->where('code', 'rooms')->firstOrFail();
        $type->attributes()->updateExistingPivot($room->id, ['is_required' => true, 'max_value' => 10]);

        $this->postJson(self::PATH, array_replace($payload, ['attributes' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors('attributes');
        foreach ([
            [$unrelated->id, true, 'attribute_id'],
            [$room->id, 50, 'value'],
            [$room->id, 'three', 'value'],
            [$single->id, [$singleOption], 'value'],
            [$single->id, $firstMulti, 'value'],
            [$multi->id, [$firstMulti, $singleOption], 'value'],
            [$multi->id, [$firstMulti, $firstMulti], 'value'],
        ] as [$attribute, $value, $error]) {
            $invalid = $payload;
            $index = $attribute === $room->id ? 0 : 1;
            $invalid['attributes'][$index] = ['attribute_id' => $attribute, 'value' => $value];
            $this->postJson(self::PATH, $invalid)->assertUnprocessable()->assertJsonValidationErrors("attributes.{$index}.{$error}");
        }

        $payload['attributes'][] = ['attribute_id' => $single->id, 'value' => $singleOption];
        $payload['attributes'][] = ['attribute_id' => $multi->id, 'value' => [$firstMulti, $secondMulti]];
        $id = $this->postJson(self::PATH, $payload)->assertCreated()
            ->assertJsonPath('data.attributes.2.value', $singleOption)
            ->assertJsonPath('data.attributes.3.value', [$firstMulti, $secondMulti])
            ->json('data.id');

        $this->patchJson(self::PATH.'/'.$id, ['property_type_id' => PropertyType::where('code', 'land')->sole()->id])
            ->assertUnprocessable()->assertJsonValidationErrors('attributes');
        $this->assertDatabaseCount('properties', 1);
        $this->assertDatabaseCount('property_attributes', 4);
        $this->assertDatabaseCount('property_attribute_options', 2);
    }

    public function test_employee_access_requires_assignment_active_membership_and_scoped_permission(): void
    {
        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $first = $this->organization($admin, 'first');
        $second = $this->organization($admin, 'second');
        $first->memberships()->create(['user_id' => $admin->id, 'membership_status' => 'active'])
            ->assignRole(AuthorizationRole::CompanyAdmin);
        $otherAdmin = User::factory()->create();
        $first->memberships()->create(['user_id' => $otherAdmin->id, 'membership_status' => 'active'])
            ->assignRole(AuthorizationRole::CompanyAdmin);
        $membership = $first->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $membership->assignRole(AuthorizationRole::CompanyEmployee);
        $foreign = $second->memberships()->create(['user_id' => $employee->id, 'membership_status' => 'active']);
        $foreign->assignRole(AuthorizationRole::CompanyEmployee);

        $this->actingAs($admin, 'web')->postJson(self::PATH, $this->payload() + ['organization_id' => $second->id])
            ->assertNotFound();
        $id = $this->postJson(self::PATH, $this->payload() + ['organization_id' => $first->id])->assertCreated()
            ->assertJsonPath('data.owner_user_id', null)->assertJsonPath('data.organization_id', $first->id)->json('data.id');
        $path = self::PATH.'/'.$id;
        $assignment = "{$path}/assignments/{$membership->id}";
        $this->putJson("{$path}/assignments/{$foreign->id}")->assertNotFound();
        try {
            DB::transaction(fn () => DB::table('property_assignments')->insert([
                'property_id' => $id,
                'organization_id' => $first->id,
                'organization_member_id' => $foreign->id,
                'assigned_by' => $admin->id,
            ]));
            $this->fail('The database must reject a cross-organization assignment.');
        } catch (QueryException $exception) {
            $this->assertContains($exception->errorInfo[0], ['23000', '23503']);
        }

        $this->actingAs($employee, 'web')->getJson($path)->assertNotFound();
        $this->getJson(self::PATH.'?organization_id='.$first->id)->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin, 'web')->putJson($assignment)->assertNoContent();
        $this->actingAs($otherAdmin, 'web')->putJson($assignment)->assertNoContent();
        $this->assertDatabaseHas('property_assignments', ['property_id' => $id, 'assigned_by' => $admin->id]);
        $this->actingAs($employee, 'web')->getJson($path)->assertOk();
        $this->getJson(self::PATH.'?organization_id='.$first->id)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->patchJson($path, ['availability_status' => 'reserved'])->assertForbidden();
        $this->patchJson($path, ['net_area' => 95])->assertOk();
        $membership->givePermissionTo(AuthorizationPermission::UpdateAssignedPropertyAvailability);
        $this->patchJson($path, ['availability_status' => 'reserved'])->assertOk();
        $this->deleteJson($path)->assertForbidden();
        $this->postJson(self::PATH, $this->payload() + ['organization_id' => $first->id])->assertForbidden();

        $membership->update(['membership_status' => 'suspended']);
        $this->getJson($path)->assertNotFound();
        $this->patchJson($path, ['availability_status' => 'available'])->assertNotFound();
        $membership->update(['membership_status' => 'active']);
        Role::findByName(AuthorizationRole::CompanyEmployee->value)->revokePermissionTo(AuthorizationPermission::UpdateAssignedProperty);
        $this->getJson($path)->assertForbidden();
        $this->patchJson($path, ['availability_status' => 'available'])->assertForbidden();
        $this->assertDatabaseHas('properties', ['id' => $id, 'availability_status' => 'reserved']);
        $this->getJson(self::PATH.'?organization_id='.$first->id)->assertForbidden();
        $this->actingAs($admin, 'web')->deleteJson($assignment)->assertNoContent();
        $this->assertDatabaseMissing('property_assignments', ['property_id' => $id]);
    }

    public function test_scalar_attributes_preserve_types_and_database_rejects_an_extra_value_column(): void
    {
        $this->actingAs($this->owner(), 'web');
        $payload = $this->payload();
        $type = PropertyType::findOrFail($payload['property_type_id']);
        $expectedValues = [];
        foreach ([
            'decimal' => ['2.125', '2.125'],
            'boolean' => [false, false],
            'text' => ['Brick', 'Brick'],
            'date' => ['2022-08-31', '2022-08-31'],
        ] as $dataType => [$value, $expected]) {
            $attribute = $this->attribute("test-{$dataType}", $dataType);
            $type->attributes()->attach($attribute);
            $payload['attributes'][] = ['attribute_id' => $attribute->id, 'value' => $value];
            $expectedValues[] = $expected;
        }

        $invalid = $payload;
        $invalid['attributes'][4]['value'] = "Brick\0wall";
        $invalid['attributes'][5]['value'] = '0000-01-01';
        $this->postJson(self::PATH, $invalid)->assertUnprocessable()
            ->assertJsonValidationErrors(['attributes.4.value', 'attributes.5.value']);

        $response = $this->postJson(self::PATH, $payload)->assertCreated();
        $this->assertSame($expectedValues, array_slice(array_column($response->json('data.attributes'), 'value'), 2));
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('property_attributes')
            ->where('property_id', $response->json('data.id'))->where('data_type', 'integer')
            ->update(['value_text' => 'An extra value']));
    }

    public function test_legacy_public_routes_omit_exact_location_and_hide_deleted_records(): void
    {
        $owner = $this->owner();
        $property = Property::factory()->for($owner, 'owner')->create(['status' => 'published']);
        $property->forceFill([
            'private_address' => 'Exact apartment address', 'private_latitude' => 33.512345,
            'private_longitude' => 36.212345, 'public_address' => 'Damascus district',
            'public_latitude' => 33.51, 'public_longitude' => 36.21, 'location_visibility' => 'approximate',
        ])->save();
        $path = '/api/v1/properties/'.$property->id;
        $this->getJson($path)->assertNotFound();
        $this->publishProperty($property, $owner);

        $this->getJson($path)->assertOk()
            ->assertJsonMissingPath('data.public_address')
            ->assertJsonMissingPath('data.public_latitude')
            ->assertJsonMissingPath('data.title')
            ->assertJsonMissingPath('data.description')
            ->assertJsonMissingPath('data.location')
            ->assertJsonMissingPath('data.private_address')
            ->assertJsonMissingPath('data.private_latitude');
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonMissingPath('data.0.private_longitude');
        $property->forceFill(['location_visibility' => 'private'])->save();
        $this->getJson($path)->assertOk()->assertJsonMissingPath('data.public_address');
        $this->actingAs($owner, 'web');
        $payload = $this->payload();
        $this->patchJson(self::PATH.'/'.$property->id, [
            'property_type_id' => $payload['property_type_id'],
            'attributes' => $payload['attributes'],
            'total_area' => 130,
        ])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.area', 130);
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonPath('data.0.area', 130);
        $this->patchJson(self::PATH.'/'.$property->id, ['availability_status' => 'sold'])->assertOk();
        $this->assertDatabaseHas('listings', ['property_id' => $property->id, 'publication_status' => 'closed']);
        $this->assertDatabaseHas('listing_status_history', ['new_status' => 'closed', 'changed_by' => $owner->id]);
        $this->patchJson(self::PATH.'/'.$property->id, ['availability_status' => 'available'])->assertOk();
        $this->getJson($path)->assertNotFound();
        $this->deleteJson(self::PATH.'/'.$property->id)->assertNoContent();
        $this->getJson($path)->assertNotFound();
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_property_lists_order_by_creation_time_then_uuid(): void
    {
        $owner = $this->owner();
        $records = [
            ['ffffffff-ffff-4fff-8fff-ffffffffffff', '2026-01-01 10:00:00'],
            ['10000000-0000-4000-8000-000000000001', '2026-01-02 10:00:00'],
            ['10000000-0000-4000-8000-000000000002', '2026-01-02 10:00:00'],
        ];

        foreach ($records as [$id, $createdAt]) {
            $property = Property::factory()->for($owner, 'owner')->create([
                'id' => $id,
                'owner_user_id' => $owner->id,
                'created_at' => $createdAt,
                'status' => 'published',
            ]);
            $this->publishProperty($property, $owner);
        }

        $expected = [$records[2][0], $records[1][0], $records[0][0]];
        $public = $this->getJson('/api/v1/properties')->assertOk()->json('data');
        $managed = $this->actingAs($owner, 'web')->getJson(self::PATH)->assertOk()->json('data');

        $this->assertSame($expected, array_column($public, 'id'));
        $this->assertSame($expected, array_column($managed, 'id'));
    }

    public function test_public_location_cannot_be_supplied_by_the_client(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner, 'web');
        $payload = $this->payload();
        $this->postJson(self::PATH, $payload + ['public_address' => 'Syria, EXACT APARTMENT ADDRESS'])
            ->assertUnprocessable()->assertJsonValidationErrors('public_address');
        $this->postJson(self::PATH, array_replace($payload, ['private_address' => "Exact\0address"]))
            ->assertUnprocessable()->assertJsonValidationErrors('private_address');
        $this->postJson(self::PATH, array_replace($payload, [
            'private_latitude' => 33.51, 'private_longitude' => 36.22,
            'public_latitude' => 33.51, 'public_longitude' => 36.22,
        ]))->assertUnprocessable()->assertJsonValidationErrors('public_latitude');

        $location = Location::query()->publicReference()->where('location_type', 'district')->firstOrFail();
        $location->forceFill([
            'requires_client_confirmation' => false,
            'public_center_latitude' => 33.50,
            'public_center_longitude' => 36.20,
        ])->save();
        $record = Property::factory()->create([
            'location_id' => $location->id,
            'location_visibility' => 'approximate',
            'status' => 'published',
        ]);
        $this->publishProperty($record, $owner);
        $path = '/api/v1/properties/'.$record->id;
        $this->getJson($path)->assertOk()->assertJsonPath('data.public_latitude', '33.50');
        $this->getJson('/api/v1/properties')->assertOk()->assertJsonPath('data.0.public_longitude', '36.20');
        $location->forceFill(['requires_client_confirmation' => true])->save();
        $this->getJson($path)->assertOk()->assertJsonMissingPath('data.public_latitude');
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $user->assignRole(AuthorizationRole::PropertyOwner);

        return $user;
    }

    private function publishProperty(Property $property, User $owner): void
    {
        $property->forceFill(['owner_user_id' => $owner->id, 'availability_status' => 'available'])->save();
        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
        $action = app(ManageListing::class);
        $draft = $action->create($owner, [
            'property_id' => $property->id, 'title' => 'Reviewed title', 'description' => 'Reviewed description',
            'purpose' => 'sale', 'advertiser_relationship' => 'owner', 'price' => '120.00',
            'currency_id' => Currency::query()->active()->firstOrFail()->id,
        ]);
        $action->submit($owner, $draft);
        $action->moderate($reviewer, $draft, ListingStatus::Published, 'Reviewed.');
    }

    private function payload(): array
    {
        $type = PropertyType::where('code', 'apartment')->sole();

        return [
            'property_type_id' => $type->id,
            'location_id' => Location::query()->where('code', 'sy-damascus-city')->sole()->id,
            'total_area' => 120,
            'net_area' => 100,
            'private_address' => 'Exact apartment address',
            'private_latitude' => 33.512345,
            'private_longitude' => 36.291234,
            'location_visibility' => 'private',
            'availability_status' => 'available',
            'attributes' => [
                ['attribute_id' => $type->attributes()->where('code', 'rooms')->firstOrFail()->id, 'value' => 3],
                ['attribute_id' => $type->attributes()->where('code', 'bathrooms')->firstOrFail()->id, 'value' => 2],
            ],
        ];
    }

    private function attribute(string $code, string $type): PropertyAttribute
    {
        return PropertyAttribute::create(['code' => $code, 'name_ar' => $code, 'name_en' => $code, 'data_type' => $type]);
    }

    private function option(PropertyAttribute $attribute, string $code): int
    {
        return $attribute->options()->create(['code' => $code, 'name_ar' => $code, 'name_en' => $code])->id;
    }

    private function organization(User $creator, string $slug): Organization
    {
        return Organization::create([
            'created_by' => $creator->id, 'organization_type' => 'company', 'name_ar' => $slug,
            'slug' => $slug, 'status' => 'active',
        ]);
    }
}
