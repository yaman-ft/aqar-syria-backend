<?php

namespace Tests\Feature;

use App\Actions\ManagePreferences;
use App\Enums\AuthorizationRole;
use App\Models\Amenity;
use App\Models\AttributeOption;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Location;
use App\Models\PreferenceAttribute;
use App\Models\PropertyAttribute;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeekerPreferencesTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PATH = '/api/v1/me/preferences';

    private User $user;

    private PropertyType $type;

    private array $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        $this->withHeader('Origin', 'http://localhost');
        $this->type = PropertyType::where('code', 'apartment')->sole();
        $this->user = User::factory()->create();
        $this->user->assignRole(AuthorizationRole::PropertySeeker);
        $this->actingAs($this->user, 'web');
        Location::query()->update(['requires_client_confirmation' => false]);
        $this->base = ['property_type_id' => $this->type->id, 'purpose' => 'rent', 'location_ids' => Location::publicReference()->limit(2)->pluck('id')->all()];
    }

    public function test_lifecycle_default_limit_and_historical_completion(): void
    {
        $this->user->assignRole(AuthorizationRole::PropertyOwner);
        config(['preferences.max_profiles_per_user' => 2]);
        $id = $this->postJson(self::PATH, $this->base)->assertCreated()->assertJsonPath('data.is_default', true)->assertJsonCount(2, 'data.location_ids')->json('data.id');
        $time = $this->user->profile()->sole()->onboarding_completed_at;
        $path = self::PATH.'/'.$id;
        $this->getJson($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $next = $this->postJson(self::PATH, $this->base)->assertCreated()->json('data.id');
        $this->postJson(self::PATH, $this->base)->assertUnprocessable();
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(2, 'data');
        $other = self::PATH.'/'.$next;
        $this->postJson($other.'/set-default')->assertOk()->assertJsonPath('data.is_default', true);
        $this->postJson($other.'/set-default')->assertOk()->assertJsonPath('data.is_default', true);
        $this->patchJson($other, ['is_active' => false])->assertOk()->assertJsonPath('data.is_default', false);
        $this->postJson($other.'/set-default')->assertUnprocessable();
        $this->getJson($path)->assertOk()->assertJsonPath('data.is_default', true);
        $this->patchJson($other, ['is_active' => true])->assertOk();
        $this->deleteJson($path)->assertNoContent();
        $this->getJson($other)->assertOk()->assertJsonPath('data.is_default', true);
        $this->deleteJson($other)->assertNoContent();
        $this->assertEquals($time, $this->user->profile()->sole()->onboarding_completed_at);
    }

    public function test_unauthorized_and_cross_user_operations(): void
    {
        $id = $this->postJson(self::PATH, $this->base)->assertCreated()->json('data.id');
        $other = User::factory()->create();
        $this->actingAs($other);
        $this->getJson(self::PATH)->assertForbidden();
        $other->assignRole(AuthorizationRole::PropertyOwner);
        $this->postJson(self::PATH, $this->base)->assertForbidden();
        $other->assignRole(AuthorizationRole::PropertySeeker);
        $path = self::PATH.'/'.$id;
        $this->getJson($path)->assertNotFound();
        $this->patchJson($path, ['name' => 'Other'])->assertNotFound();
        $this->postJson($path.'/set-default')->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
        $other->forceFill(['email_verified_at' => null])->save();
        $this->getJson(self::PATH)->assertForbidden();
        $other->forceFill(['email_verified_at' => now(), 'status' => 'suspended'])->save();
        $this->getJson(self::PATH)->assertForbidden();
        $this->getJson(self::PATH)->assertUnauthorized();
    }

    public function test_core_fields_ranges_and_patch_are_atomic(): void
    {
        $this->postJson(self::PATH, [])->assertUnprocessable()->assertJsonValidationErrors(['purpose', 'property_type_id', 'location_ids']);
        foreach ([['user_id' => 1], ['location_ids' => []], ['location_ids' => array_fill(0, 2, $this->base['location_ids'][0])],
            ['location_ids' => ['11111111-1111-4111-8111-111111111111']], ['property_type_id' => 99999], ['currency_id' => 99999],
            ['min_price' => 0], ['min_area' => 3, 'max_area' => 2], ['min_area' => -1]] as $invalid) {
            $this->postJson(self::PATH, array_replace($this->base, $invalid))->assertUnprocessable();
        }
        $this->assertNull($this->user->profile?->onboarding_completed_at);
        $currency = Currency::firstOrFail()->id;
        $id = $this->postJson(self::PATH, $this->base + ['max_price' => '500', 'currency_id' => $currency, 'notes' => 'Private'])->assertCreated()->json('data.id');
        $path = self::PATH.'/'.$id;
        $this->patchJson($path, ['min_price' => 501])->assertUnprocessable();
        $this->patchJson($path, ['currency_id' => null])->assertUnprocessable();
        $this->patchJson($path, ['max_price' => null, 'currency_id' => null])->assertOk()->assertJsonPath('data.notes', 'Private')->assertJsonPath('data.max_price', null);
    }

    public function test_criteria_replace_retain_and_validate_options(): void
    {
        $definition = $this->type->attributes()->where('data_type', 'integer')->wherePivot('is_filterable', true)->firstOrFail();
        $criterion = ['attribute_id' => $definition->id, 'operator' => 'between', 'value' => ['min' => 2, 'max' => 4]];
        $amenity = Amenity::firstOrFail()->id;
        $id = $this->postJson(self::PATH, $this->base + ['attributes' => [$criterion], 'amenities' => [['amenity_id' => $amenity]]])
            ->assertCreated()->assertJsonPath('data.attributes.0.value.max', 4)->json('data.id');
        $path = self::PATH.'/'.$id;
        foreach ([['operator' => 'in'], ['value' => ['min' => 4, 'max' => 2]], ['value' => ['min' => false, 'max' => 2]], ['attribute_id' => 999999]] as $bad) {
            $this->patchJson($path, ['attributes' => [array_replace($criterion, $bad)]])->assertUnprocessable();
        }
        $other = PropertyType::whereDoesntHave('attributes', fn ($q) => $q->where('attributes.id', $definition->id))->firstOrFail();
        $this->patchJson($path, ['property_type_id' => $other->id])->assertUnprocessable();
        $multi = $this->type->attributes()->where('data_type', 'multi_select')->firstOrFail();
        $this->type->attributes()->updateExistingPivot($multi->id, ['is_filterable' => true]);
        $option = $multi->options()->firstOrFail();
        $criterion = ['attribute_id' => $multi->id, 'operator' => 'in', 'value' => [$option->id]];
        $this->patchJson($path, ['attributes' => [$criterion]])->assertOk()->assertJsonPath('data.attributes.0.value.0', $option->id);
        foreach ([[], [$option->id, $option->id], [99999]] as $bad) {
            $this->patchJson($path, ['attributes' => [array_replace($criterion, ['value' => $bad])]])->assertUnprocessable();
        }
        $option->update(['is_active' => false]);
        $this->patchJson($path, ['notes' => 'retain'])->assertUnprocessable();
        $this->patchJson($path, ['property_type_id' => $other->id, 'attributes' => [], 'amenities' => []])->assertOk()->assertJsonCount(0, 'data.attributes');
    }

    public function test_each_scalar_type_and_single_select_round_trip(): void
    {
        $criteria = [];
        foreach (['boolean' => false, 'date' => '2027-01-02', 'text' => 'Balcony', 'decimal' => '0.000', 'integer' => 0] as $type => $value) {
            $attribute = PropertyAttribute::create(['code' => 'test_'.$type, 'name_ar' => $type, 'name_en' => $type, 'data_type' => $type]);
            $this->type->attributes()->attach($attribute->id, ['is_filterable' => true]);
            $criteria[] = ['attribute_id' => $attribute->id, 'operator' => 'eq', 'value' => $value];
        }
        $select = $this->type->attributes()->where('data_type', 'single_select')->wherePivot('is_filterable', true)->firstOrFail();
        $option = $select->options()->firstOrFail();
        $criteria[] = ['attribute_id' => $select->id, 'operator' => 'eq', 'value' => $option->id];
        $response = $this->postJson(self::PATH, $this->base + ['attributes' => $criteria])->assertCreated();
        $saved = collect($response->json('data.attributes'))->keyBy('attribute_id');
        foreach ($criteria as $item) {
            $this->assertSame($item['value'], $saved[$item['attribute_id']]['value']);
        }
        $path = self::PATH.'/'.$response->json('data.id');
        $foreign = AttributeOption::where('attribute_id', '!=', $select->id)->firstOrFail();
        $this->patchJson($path, ['attributes' => [['attribute_id' => $select->id, 'operator' => 'eq', 'value' => $foreign->id]]])->assertUnprocessable();
    }

    public function test_personal_profile_is_independent_and_validates_merged_country(): void
    {
        $country = Country::firstOrFail();
        $other = Country::create(['code' => 'XX', 'name_ar' => 'X', 'name_en' => 'X']);
        $this->patchJson('/api/v1/me', ['first_name' => 'Maya', 'country_id' => $country->id, 'residence_location_id' => $this->base['location_ids'][0]])
            ->assertOk()->assertJsonPath('data.profile.country_id', $country->id);
        $this->patchJson('/api/v1/me', ['country_id' => $other->id])->assertUnprocessable();
        $this->patchJson('/api/v1/me', ['country_id' => $other->id, 'residence_location_id' => null])->assertOk();
        foreach (['roles', 'password', 'email', 'status', 'onboarding_completed_at', 'email_verified_at', 'permissions'] as $key) {
            $this->patchJson('/api/v1/me', [$key => 'forbidden'])->assertUnprocessable();
        }
        $this->assertNull($this->user->profile()->sole()->onboarding_completed_at);
    }

    public function test_failed_child_insert_rolls_back_parent_children_and_onboarding(): void
    {
        PreferenceAttribute::created(function () {
            throw new \RuntimeException('Simulated child write failure');
        });
        $attribute = $this->type->attributes()->where('data_type', 'integer')->wherePivot('is_filterable', true)->firstOrFail();
        try {
            app(ManagePreferences::class)->execute($this->user, 'save', input: $this->base + [
                'attributes' => [['attribute_id' => $attribute->id, 'operator' => 'eq', 'value' => 3]],
            ]);
            $this->fail('Expected child failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated child write failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('property_preferences', 0);
        $this->assertDatabaseCount('preference_locations', 0);
        $this->assertNull($this->user->profile?->onboarding_completed_at);
    }

    public function test_database_rejects_duplicate_default_location_and_broken_reference(): void
    {
        $record = $this->postJson(self::PATH, $this->base)->assertCreated()->json('data.id');
        $next = $this->postJson(self::PATH, $this->base)->assertCreated()->json('data.id');
        foreach ([fn () => DB::table('property_preferences')->where('id', $next)->update(['is_default' => true]),
            fn () => DB::table('preference_locations')->insert(['property_preference_id' => $record, 'location_id' => $this->base['location_ids'][0]]),
            fn () => DB::table('preference_locations')->insert(['property_preference_id' => 999999, 'location_id' => $this->base['location_ids'][0]])] as $write) {
            try {
                DB::transaction($write);
                $this->fail('Expected database constraint violation.');
            } catch (QueryException $e) {
                $this->assertStringStartsWith('23',$e->errorInfo[0]);
            }
        }
    }
}
