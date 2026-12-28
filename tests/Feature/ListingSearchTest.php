<?php

namespace Tests\Feature;

use App\Actions\ListingSearch;
use App\Actions\ManagePreferences;
use App\Actions\MatchListings;
use App\Enums\AuthorizationRole;
use App\Models\Amenity;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListingSearchTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const SEARCH = '/api/v1/listings';

    private const REC = '/api/v1/me/recommended-listings';

    private User $user;

    private Location $city;

    private PropertyType $type;

    private int $currency;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        $this->withHeader('Origin', 'http://localhost');
        $this->user = User::factory()->create();
        $this->user->assignRole(AuthorizationRole::PropertySeeker);
        Location::query()->update(['requires_client_confirmation' => false]);
        $this->city = Location::where('code', 'sy-damascus-city')->sole();
        $this->city->forceFill(['public_center_latitude' => 33.51, 'public_center_longitude' => 36.29])->save();
        $this->type = PropertyType::where('code', 'apartment')->sole();
        $this->currency = Currency::active()->firstOrFail()->id;
    }

    private function listing(array $fields = [], array $physical = []): Listing
    {
        $property = Property::factory()->for($this->user, 'owner')->create($physical + ['owner_user_id' => $this->user->id, 'location_id' => $this->city->id,
            'property_type_id' => $this->type->id, 'total_area' => 120, 'availability_status' => 'available', 'location_visibility' => 'approximate']);
        $at = now()->startOfSecond()->subDay();
        $listing = new Listing;
        $listing->forceFill($fields + ['property_id' => $property->id, 'created_by' => $this->user->id, 'title' => 'Reviewed apartment', 'description' => 'Private narrative',
            'slug' => 'test-'.++$this->sequence, 'purpose' => 'sale', 'price' => '120.09', 'advertiser_relationship' => 'owner', 'currency_id' => $this->currency,
            'publication_status' => 'published', 'published_at' => $at, 'approved_at' => $at, 'approved_by' => $this->user->id, 'expires_at' => $at->copy()->addHours(360)])->save();

        return $listing;
    }

    private function preference(array $fields = [])
    {
        return app(ManagePreferences::class)->execute($this->user, 'save', input: $fields + ['purpose' => 'sale', 'location_ids' => [$this->city->parent_id],
            'property_type_id' => $this->type->id]);
    }

    public function test_combined_search_hierarchy_ranges_and_stable_order(): void
    {
        $first = $this->listing();
        $second = $this->listing(['price' => '120.10']);
        $this->listing(['purpose' => 'rent', 'rental_period' => 'month']);
        $this->listing(['currency_id' => Currency::where('id', '!=', $this->currency)->firstOrFail()->id]);
        $filters = ['location_ids' => [$this->city->id, $this->city->parent_id], 'country_id' => $this->city->country_id,
            'keyword' => 'reviewed', 'property_type_id' => $this->type->id, 'purpose' => 'sale', 'min_price' => '120.09', 'max_price' => '120.10', 'currency_id' => $this->currency,
            'min_area' => 100, 'max_area' => 130, 'sort' => 'price_asc', 'per_page' => 1];
        $url = self::SEARCH.'?'.http_build_query($filters);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonPath('data.0.id', $second->id);
        $this->getJson($url.'&page=3')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::SEARCH.'?keyword=Private')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::SEARCH.'?keyword=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::SEARCH.'?purpose=rent&rental_period=year')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::SEARCH.'?location_id='.$this->city->parent_id)->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_select_options_and_between_use_real_property_values(): void
    {
        $listing = $this->listing();
        $this->listing();
        $property = $listing->property;
        $filters = [];
        foreach (['single_select', 'multi_select', 'integer'] as $kind) {
            $attribute = $this->type->attributes()->where('data_type', $kind)->wherePivot('is_filterable', true)->firstOrFail();
            $fields = ['attribute_id' => $attribute->id, 'data_type' => $kind, 'property_type_id' => $this->type->id];
            if ($kind === 'integer') {
                $property->attributeValues()->create($fields + ['value_integer' => 3]);
                $filters[] = ['attribute_id' => $attribute->id, 'operator' => 'between', 'value' => ['min' => 2, 'max' => 4]];
            } else {
                $options = $attribute->options()->limit(2)->pluck('id')->all();
                if ($kind === 'multi_select') {
                    $property->attributeValues()->create($fields)->selectedOptions()->attach($options[0], ['attribute_id' => $attribute->id]);
                } else {
                    $property->attributeValues()->create($fields + ['attribute_option_id' => $options[0]]);
                }
                $filters[] = ['attribute_id' => $attribute->id, 'operator' => 'in', 'value' => $options];
            }
        }
        $url = self::SEARCH.'?property_type_id='.$this->type->id.'&attributes=';
        $this->getJson($url.rawurlencode(json_encode($filters)))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $listing->id);
        $copy = $listing->replicate();
        $copy->slug = 'second-matching-listing';
        $copy->save();
        $next = $this->getJson($url.rawurlencode(json_encode($filters)).'&per_page=1')->assertOk()->json('links.next');
        $this->assertNotNull($next);
        $this->getJson($next)->assertOk()->assertJsonPath('data.0.id', $listing->id);
        $filters[0]['operator'] = 'gte';
        $this->getJson($url.rawurlencode(json_encode($filters)))->assertUnprocessable();
    }

    public function test_nonpublic_states_and_ineligible_property_are_absent_from_all_three_results(): void
    {
        $eligible = $this->listing();
        foreach (['draft', 'pending_review', 'rejected', 'suspended', 'archived', 'closed', 'expired'] as $state) {
            $this->listing(['publication_status' => $state]);
        }
        $this->listing()->delete();
        $this->listing()->property->delete();
        $this->listing([], ['availability_status' => 'reserved']);
        $this->preference();
        $this->actingAs($this->user);
        foreach ([self::SEARCH, self::SEARCH.'/map?north=35&south=32&east=37&west=36', self::REC] as $url) {
            $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $eligible->id);
        }
    }

    public function test_query_count_is_independent_of_page_size(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->listing();
        }
        $this->preference();
        $this->actingAs($this->user);
        foreach ([self::REC, self::SEARCH] as $endpoint) {
            DB::enableQueryLog();
            foreach ([1, 8] as $size) {
                DB::flushQueryLog();
                $this->getJson($endpoint.'?per_page='.$size)->assertOk()->assertJsonCount($size, 'data');
                $counts[$size] = count(DB::getQueryLog());
            }
            DB::disableQueryLog();
            $this->assertLessThanOrEqual($counts[1], $counts[8]);
        }
    }

    public function test_postgres_public_search_plan_on_synthetic_inventory(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL EXPLAIN ANALYZE');
        }
        for ($i = 0; $i < 100; $i++) {
            $original = $this->listing();
            $fields = $original->getAttributes();
            unset($fields['id']);
            $rows = [];
            for ($j = 1; $j <= 19; $j++) {
                $rows[] = array_replace($fields, ['slug' => $original->slug.'-'.$j, 'price' => 100 + $i * 10 + $j,
                    'publication_status' => $j % 3 === 0 ? 'draft' : 'published']);
            }
            DB::table('listings')->insert($rows);
        }
        DB::statement('ANALYZE listings');
        DB::statement('ANALYZE properties');
        $search = app(ListingSearch::class);
        $query = $search->order($search->query(['purpose' => 'sale', 'currency_id' => $this->currency, 'min_price' => '700', 'max_price' => '709']), 'price_asc')->limit(21);
        $row = DB::selectOne('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$query->toSql(), $query->getBindings());
        $plan = json_decode(array_values((array) $row)[0], true, flags: JSON_THROW_ON_ERROR)[0];
        $this->assertGreaterThan(0, $plan['Plan']['Actual Rows']);
        $this->assertLessThanOrEqual(21, $plan['Plan']['Actual Rows']);
        $amenity = Amenity::active()->firstOrFail();
        $original->property->amenities()->attach($amenity->id);
        $profile = $this->preference(['amenities' => [['amenity_id' => $amenity->id]]]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $memory = memory_get_usage();
        [$page] = app(MatchListings::class)->results($profile, ['per_page' => 20]);
        $retained = memory_get_usage() - $memory;
        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame(1, (int) $page->first()->matched_weight);
        $ranking = collect($log)->first(fn ($entry) => str_contains($entry['query'], 'AS matched_weight'));
        $row = DB::selectOne('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$ranking['query'], $ranking['bindings']);
        $rankPlan = json_decode(array_values((array) $row)[0], true, flags: JSON_THROW_ON_ERROR)[0];
        if (getenv('AQAR_REPORT_SEARCH_PLAN') === '1') {
            foreach (['budget' => $plan, 'ranking' => $rankPlan] as $name => $result) {
                preg_match_all('/"Index Name":"([^"]+)"/', json_encode($result), $indexes);
                fwrite(STDERR, json_encode(['name' => $name, 'rows' => $result['Plan']['Actual Rows'], 'milliseconds' => $result['Execution Time'],
                    'shared_hits' => $result['Plan']['Shared Hit Blocks'], 'indexes' => array_values(array_unique($indexes[1])),
                    'rank_page_retained_bytes' => $retained, 'rank_queries' => count($log)]).PHP_EOL);
            }
        }
    }

    public function test_get_body_cannot_override_query_validation_or_pagination(): void
    {
        $listing = $this->listing();
        $this->json('GET', self::SEARCH.'?purpose=sale&min_price=1', ['currency_id' => $this->currency])
            ->assertUnprocessable()->assertJsonValidationErrors('currency_id');
        $this->json('GET', self::SEARCH.'?page=1', ['page' => 99999, 'location_ids' => 'invalid'])
            ->assertOk()->assertJsonPath('data.0.id', $listing->id);
        $this->json('GET', self::SEARCH.'/map?north=30&south=32&east=37&west=36', ['north' => 35])
            ->assertUnprocessable()->assertJsonValidationErrors('north');
        $this->preference();
        $this->actingAs($this->user)->json('GET', self::REC.'?page=1', ['page' => 99999])
            ->assertOk()->assertJsonPath('data.0.id', $listing->id);
    }

    public function test_invalid_filters(): void
    {
        foreach ([['min_price' => 1], ['min_area' => 3, 'max_area' => 1], ['property_type_id' => 999999], ['sort' => 'custom'], ['per_page' => 80], ['page' => 10001],
            ['availability_status' => 'sold'], ['keyword' => str_repeat('x', 101)], ['purpose' => 'rent', 'min_price' => 0, 'currency_id' => $this->currency],
            ['attributes' => '{}'], ['attributes' => 'invalid'], ['amenity_ids' => [999999]], ['min_price' => '1e12']] as $filters) {
            $this->getJson(self::SEARCH.'?'.http_build_query($filters))->assertUnprocessable();
        }
    }

    public function test_global_recommendation_scores_missing_false_and_required_criteria(): void
    {
        $best = $this->listing();
        $unknown = $this->listing();
        $loser = $this->listing();
        $missingRequired = $this->listing();
        $definition = $this->type->attributes()->where('data_type', 'boolean')->firstOrFail();
        $this->type->attributes()->updateExistingPivot($definition->id, ['is_filterable' => true]);
        foreach ([[$best, false], [$loser, true]] as [$listing,$value]) {
            $listing->property->attributeValues()->create(['attribute_id' => $definition->id, 'property_type_id' => $this->type->id, 'data_type' => 'boolean', 'value_boolean' => $value]);
        }
        [$required,$preferred,$optional] = Amenity::active()->limit(3)->pluck('id')->all();
        foreach ([$best, $unknown, $loser] as $listing) {
            $listing->property->amenities()->attach($required);
        }
        $best->property->amenities()->attach($preferred);
        $loser->property->amenities()->attach($preferred);
        $profile = $this->preference(['amenities' => [['amenity_id' => $required, 'importance' => 'required'], ['amenity_id' => $preferred], ['amenity_id' => $optional, 'importance' => 'optional']],
            'attributes' => [['attribute_id' => $definition->id, 'operator' => 'eq', 'value' => false]]]);
        $this->actingAs($this->user, 'web');
        $url = self::REC.'?per_page=1';
        $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.0.preference_id', $profile->id)
            ->assertJsonPath('data.0.id', $best->id)->assertJsonPath('data.0.match_score', 100);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonPath('data.0.id', $loser->id)->assertJsonPath('data.0.match_score', 50);
        $this->getJson($url.'&page=3')->assertOk()->assertJsonPath('data.0.id', $unknown->id)->assertJsonPath('data.0.match_score', 0)
            ->assertJsonPath('data.0.unknown_criteria.0.key', 'attribute.'.$definition->id);
        $this->getJson($url.'&page=4')->assertOk()->assertJsonCount(0, 'data');
        $criterion = ['attribute_id' => $definition->id, 'operator' => 'eq', 'value' => false];
        $search = self::SEARCH.'?'.http_build_query(['attributes' => json_encode([$criterion]), 'property_type_id' => $this->type->id, 'amenity_ids' => [$required, $preferred]]);
        $this->getJson($search)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $best->id);
        $this->preference(['attributes' => [$criterion + ['importance' => 'required']]]);
        $id = $this->user->preferences()->max('id');
        $this->getJson(self::REC.'?preference_id='.$id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.match_score', 100);
    }

    public function test_authorization_period_and_currency(): void
    {
        $this->getJson(self::REC)->assertUnauthorized();
        $this->actingAs($this->user)->getJson(self::REC)->assertNotFound();
        $profile = $this->preference(['purpose' => 'rent', 'max_price' => '121', 'currency_id' => $this->currency]);
        $rent = $this->listing(['purpose' => 'rent', 'rental_period' => 'month']);
        $this->listing(['purpose' => 'rent', 'rental_period' => 'year']);
        $this->listing(['purpose' => 'rent', 'rental_period' => 'month', 'currency_id' => Currency::where('id', '!=', $this->currency)->firstOrFail()->id]);
        $this->getJson(self::REC)->assertUnprocessable();
        $this->getJson(self::REC.'?rental_period=month')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $rent->id);
        $this->getJson(self::REC.'?user_id=9')->assertUnprocessable();
        $unbounded = $this->preference(['purpose' => 'rent', 'currency_id' => $this->currency]);
        $this->getJson(self::REC.'?preference_id='.$unbounded->id)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.match_score', 100);
        $other = User::factory()->create();
        $this->actingAs($other)->getJson(self::REC)->assertForbidden();
        $other->assignRole(AuthorizationRole::PropertySeeker);
        $this->getJson(self::REC.'?preference_id='.$profile->id)->assertNotFound();
        $this->actingAs($this->user);
        app(ManagePreferences::class)->execute($this->user, 'save', (string) $profile->id, ['is_active' => false]);
        $this->getJson(self::REC.'?preference_id='.$profile->id)->assertNotFound();
    }

    public function test_map_privacy_visibility_and_limit(): void
    {
        $url = self::SEARCH.'/map?north=34&south=33&east=37&west=36';
        $visible = $this->listing();
        $this->listing([], ['location_visibility' => 'private']);
        $this->listing([], ['private_latitude' => 33.51, 'private_longitude' => 36.29]);
        $this->listing(['publication_status' => 'draft']);
        $this->listing(['publication_status' => 'suspended']);
        $past = now()->subDays(20)->startOfSecond();
        $this->listing(['published_at' => $past, 'expires_at' => $past->copy()->addHours(360)]);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonPath('data.0.public_latitude', '33.51')->assertJsonPath('data.0.cover_image', null)
            ->assertJsonMissingPath('data.0.private_latitude');
        $this->listing();
        $this->getJson($url.'&limit=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.truncated', true);
        $this->getJson(self::SEARCH.'/map?north=35&south=34&east=37&west=36')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::SEARCH.'/map')->assertUnprocessable();
        $this->getJson($url.'&north=32')->assertUnprocessable();
    }

    public function test_a_confirmed_district_without_a_center_uses_its_confirmed_city_center(): void
    {
        $district = Location::where('code', 'sy-damascus-mezzeh')->sole();
        $listing = $this->listing([], ['location_id' => $district->id,
            'private_latitude' => 33.512345, 'private_longitude' => 36.292345]);
        $map = self::SEARCH.'/map?north=34&south=33&east=37&west=36&location_id='.$this->city->parent_id;
        $detail = self::SEARCH.'/'.$listing->slug;

        $this->getJson($map)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id)->assertJsonPath('data.0.public_latitude', '33.51')
            ->assertJsonPath('data.0.public_longitude', '36.29');
        $this->getJson($detail)->assertOk()->assertJsonPath('data.id', $listing->id)
            ->assertJsonPath('data.public_latitude', '33.51')->assertJsonPath('data.public_longitude', '36.29')
            ->assertJsonMissingPath('data.private_latitude');

        $district->forceFill(['public_center_latitude' => 33.52, 'public_center_longitude' => 36.30])->save();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.public_latitude', '33.52');
        $this->getJson(self::SEARCH.'/map?north=33.515&south=33.505&east=36.295&west=36.285')
            ->assertOk()->assertJsonCount(0, 'data');

        $district->forceFill(['requires_client_confirmation' => true])->save();
        $this->getJson($detail)->assertOk()->assertJsonMissingPath('data.public_latitude');
        $this->getJson($map)->assertOk()->assertJsonCount(0, 'data');
    }
}
