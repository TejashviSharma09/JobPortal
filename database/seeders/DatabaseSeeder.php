<?php

namespace Database\Seeders;

use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {   
        // User::factory()->create([
        //     'name' => 'TJ Test',
        //     'email' => 'tj-test@example.com',
        // ]);

        $this->callWith(RecruitmentVolumeSeeder::class, [
            'companies' => 3,
            'candidates' => 30,
            'jobs' => 30,
            'applicationsPerCandidate' => 4,
        ]);

        /*
        
        User::factory(100)->create();
        $users = User::all()->shuffle();
        
        for( $i = 0; $i < 20; $i ) {
            Employer::factory()->create([
                "user_id" => $users->pop()->id, 
            ]);
        }

        $employers = Employer::all(); 
        for( $i = 0; $i < 100; $i ) {
            Job::factory()->create([
                "employer_id" => $employers->random()->id, 
            ]);
        }

        foreach( $users as $user ) {
            $jobs = Job::inRandomOrder()->take(rand(1,4))->get();

            foreach( $jobs as $job ) {
                JobApplication::factory()->create([
                    "job_id" => $job->id,
                    "user_id" => $user->id,
                ]);
            }
        }

 
        // Job::factory(30)->create();

        // User::factory(10)->create();
        */
        
    }
}
