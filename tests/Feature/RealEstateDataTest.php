<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Database\Seeders\RealEstateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatesLegacyMigrations;
use Tests\TestCase;

class RealEstateDataTest extends TestCase
{
    use IsolatesLegacyMigrations;

    public function test_existing_accounts_gain_a_domain_uuid_and_keep_their_session_id(): void
    {
        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php'])
            ->assertSuccessful();

        $id = DB::table('users')->insertGetId([
            'name' => 'Existing User',
            'email' => 'existing@example.test',
            'password' => 'existing-password-hash',
        ]);
        DB::table('sessions')->insert([
            'id' => 'existing-session',
            'user_id' => $id,
            'payload' => '',
            'last_activity' => 0,
        ]);

        $this->artisan('migrate')->assertSuccessful();

        $user = User::findOrFail($id);
        $this->assertTrue(Str::isUuid($user->uuid));
        $this->assertSame('normal_user', $user->accountRole->name);
        $this->assertSame('existing-password-hash', $user->getRawOriginal('password'));
        $this->assertDatabaseHas('sessions', ['id' => 'existing-session', 'user_id' => $id]);
    }

    public function test_sample_records_connect_listings_projects_and_alerts(): void
    {
        $this->artisan('migrate')->assertSuccessful();

        $this->seed(RealEstateSeeder::class);

        $property = Property::sole();
        $buyer = $property->favoritedBy()->sole();
        $this->assertSame($property->id, $buyer->favorites()->sole()->id);
        $this->assertSame($buyer->uuid, $property->reviews()->sole()->user->uuid);
        $this->assertSame('owner', $property->owner->accountRole->name);
        $this->assertSame('Mezzeh', $property->address->district);
        $this->assertSame($buyer->uuid, $buyer->smartAlerts()->sole()->notifications()->sole()->user->uuid);
        $this->assertDatabaseHas('media', ['type' => 'tour_360', 'property_id' => null]);
        $this->assertDatabaseCount('payment_plans', 1);
        $this->assertFalse($property->is_featured);

        $property->status = 'featured';
        $property->save();

        $this->assertTrue($property->refresh()->is_featured);
    }
}
