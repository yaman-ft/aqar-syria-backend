<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AlertNotification;
use App\Models\Company;
use App\Models\Developer;
use App\Models\Location;
use App\Models\Media;
use App\Models\PaymentPlan;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\Property;
use App\Models\Review;
use App\Models\SmartAlert;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RealEstateSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $owner = User::factory()->create(['role' => 'owner']);
            $buyer = User::factory()->create();
            $companyUser = User::factory()->create(['role' => 'company']);
            $developerUser = User::factory()->create(['role' => 'developer']);

            $company = Company::factory()->for($companyUser)->create(['verified_badge' => true]);
            Agent::factory()->for($company)->create();
            $developer = Developer::factory()->for($developerUser)->create();

            $location = Location::firstOrCreate([
                'governorate' => 'Damascus',
                'city' => 'Damascus',
                'district' => 'Mezzeh',
            ]);

            $property = Property::factory()->for($owner, 'owner')->for($company)->for($location, 'address')->create([
                'status' => 'published',
            ]);
            Media::factory()->for($property)->create();
            $buyer->favorites()->attach($property);
            Review::factory()->for($buyer)->for($property)->create();

            $alert = SmartAlert::factory()->for($buyer)->create();
            AlertNotification::factory()->for($buyer)->for($alert)->create();

            $project = Project::factory()->for($developer)->create();
            ProjectPhase::factory()->for($project)->create();
            PaymentPlan::factory()->for($project)->create();
            Media::factory()->forProject($project)->create();
        });
    }
}
