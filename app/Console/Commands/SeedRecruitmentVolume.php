<?php

namespace App\Console\Commands;

use Database\Seeders\RecruitmentVolumeSeeder;
use Illuminate\Console\Command;

class SeedRecruitmentVolume extends Command
{
    protected $signature = 'jobs:seed-volume
        {--companies=30} {--candidates=3000} {--jobs=3000}
        {--applications-per-candidate=8} {--confirm : Confirm this is a disposable database}';

    protected $description = 'Append synthetic recruitment data to a disposable local/test database';

    public function handle(): int
    {
        if (!app()->environment(['local', 'testing']) || !$this->option('confirm')) {
            $this->error('Requires local/testing environment and --confirm.');
            return self::FAILURE;
        }

        $counts = [];
        foreach (['companies', 'candidates', 'jobs', 'applications-per-candidate'] as $option) {
            $value = filter_var($this->option($option), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value === false) {
                $this->error("Invalid positive integer: {$option}");
                return self::FAILURE;
            }
            $counts[] = $value;
        }
        if ($counts[3] > min($counts[2], 30)) {
            $this->error('Applications per candidate must not exceed min(jobs, 30).');
            return self::FAILURE;
        }

        app(RecruitmentVolumeSeeder::class)->run(...$counts);
        $this->info('Synthetic data appended successfully.');
        return self::SUCCESS;
    }
}