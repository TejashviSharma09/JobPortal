<?php

namespace Database\Seeders;

use App\Enums\EmploymentType;
use App\Enums\SalaryPeriod;
use App\Enums\WorkArrangement;
use App\Models\CandidateProfile;
use App\Models\Category;
use App\Models\Company;
use App\Models\Employer;
use App\Models\Job;
use App\Models\Location;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class RecruitmentVolumeSeeder extends Seeder
{
    public function run(int $companies = 30, int $candidates = 3000, int $jobs = 3000, int $applicationsPerCandidate = 8): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Synthetic recruitment data is only allowed in local/testing environments.');
        }
        if ($companies < 1 || $candidates < 1 || $jobs < 1 || $applicationsPerCandidate < 1
            || $applicationsPerCandidate > min($jobs, 30)) {
            throw new InvalidArgumentException('Positive counts required; applications per candidate must be at most min(jobs, 30).');
        }

        $categories = collect(Job::$categories)->mapWithKeys(fn ($name) => [
            $name => Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id,
        ]);
        $locations = collect([['Rajasthan', 'Jaipur'], ['Karnataka', 'Bengaluru'], ['Maharashtra', 'Pune']])
            ->map(fn ($location) => Location::firstOrCreate([
                'country_code' => 'IN', 'region' => $location[0], 'city' => $location[1],
            ]));
        $skillIds = collect(['PHP', 'Laravel', 'SQL', 'JavaScript', 'Python', 'Docker', 'AWS', 'Excel'])
            ->map(fn ($name) => Skill::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id);

        $employers = [];
        for ($i = 0; $i < $companies; $i++) {
            $company = Company::factory()->create();
            $owner = User::factory()->create(['email' => Str::uuid().'@example.test']);
            $company->users()->attach($owner->id, ['role' => 'owner', 'status' => 'active']);
            foreach (User::factory()->count(2)->state(fn () => ['email' => Str::uuid().'@example.test'])->create() as $recruiter) {
                $company->users()->attach($recruiter->id, ['role' => 'recruiter', 'status' => 'active']);
            }
            $employer = Employer::factory()->for($owner)->create(['company_name' => $company->name, 'company_id' => $company->id]);
            $employers[] = [$company->id, $owner->id, $employer->id];
        }

        $jobIds = [];
        for ($i = 0; $i < $jobs; $i++) {
            [$company, $owner, $employer] = $employers[$i % $companies];
            $category = $categories->keys()->random();
            $location = $locations->random();
            $salary = fake()->numberBetween(30000, 180000);
            $created = now()->subDays(fake()->numberBetween(1, 90));
            $jobIds[] = Job::factory()->create([
                'company_id' => $company, 'created_by' => $owner, 'employer_id' => $employer,
                'category_id' => $categories[$category], 'category' => $category,
                'location_id' => $location->id, 'location' => $location->city,
                'salary' => $salary, 'salary_min' => $salary, 'salary_max' => $salary * 1.4,
                'currency' => 'INR', 'salary_period' => SalaryPeriod::Monthly,
                'employment_type' => EmploymentType::FullTime, 'work_arrangement' => WorkArrangement::Hybrid,
                'created_at' => $created, 'updated_at' => $created, 'published_at' => $created,
            ])->id;
        }

        $rows = [];
        for ($i = 0; $i < $candidates; $i++) {
            $profile = CandidateProfile::factory()->for(User::factory()->state(fn () => ['email' => Str::uuid().'@example.test']))
                ->create(['location_id' => $locations->random()->id]);
            $profile->skills()->attach($skillIds->random(3)->all());

            // Skew traffic towards one popular job, without duplicate pairs.
            $selected = [0 => true];
            while (count($selected) < $applicationsPerCandidate) {
                $selected[random_int(0, $jobs - 1)] = true;
            }
            foreach (array_keys($selected) as $index) {
                $salary = fake()->numberBetween(30000, 200000);
                $timestamp = now();
                $rows[] = [
                    'job_id' => $jobIds[$index], 'user_id' => $profile->user_id,
                    'expected_salary' => $salary, 'expected_salary_amount' => $salary,
                    'expected_salary_currency' => 'INR', 'expected_salary_period' => SalaryPeriod::Monthly->value,
                    'created_at' => $timestamp, 'updated_at' => $timestamp,
                ];
                if (count($rows) === 100) {
                    DB::table('job_applications')->insert($rows);
                    $rows = [];
                }
            }
        }
        if ($rows) {
            DB::table('job_applications')->insert($rows);
        }

        // Seed initial history for bulk inserts (which bypass model events).
        foreach (array_chunk($jobIds, 500) as $ids) {
            DB::table('job_applications')->select('id', 'user_id', 'created_at')
                ->whereIn('job_id', $ids)->chunkById(500, function ($applications) {
                    DB::table('application_status_histories')->insert($applications->map(fn ($application) => [
                        'job_application_id' => $application->id, 'actor_id' => $application->user_id,
                        'from_status' => null, 'to_status' => 'applied', 'source' => 'fixture',
                        'occurred_at' => $application->created_at,
                    ])->all());
                });
        }

        // Archive a subset without deleting application history.
        foreach (array_chunk(array_slice($jobIds, 1, intdiv($jobs, 10)), 100) as $ids) {
            Job::whereKey($ids)->update(['status' => 'closed', 'closed_at' => now()]);
            Job::whereKey($ids)->delete();
        }
    }
}