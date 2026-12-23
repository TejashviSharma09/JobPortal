<?php

namespace App\Console\Commands;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuditRecruitmentIntegrity extends Command
{
    protected $signature = 'jobs:audit-integrity';
    protected $description = 'Read-only preflight for application uniqueness and legacy ownership migration';

    public function handle(): int
    {
        $duplicates = DB::table('job_applications')
            ->select('job_id', 'user_id')->selectRaw('COUNT(*) AS total')
            ->groupBy('job_id', 'user_id')->havingRaw('COUNT(*) > 1');
        $owners = DB::table('employers')->whereNotNull('user_id')
            ->select('user_id')->selectRaw('COUNT(*) AS total')
            ->groupBy('user_id')->havingRaw('COUNT(*) > 1');

        $duplicateGroups = $this->groupCount($duplicates);
        $ownerGroups = $this->groupCount($owners);

        $this->table(['Integrity checks', 'Count'], [
            ['Duplicate application pairs', $duplicateGroups],
            ['Duplicate legacy employer owners', $ownerGroups],
            ['Ownerless legacy employers', DB::table('employers')->whereNull('user_id')->count()],
            ['Listings without company', DB::table('job_listings')->whereNull('company_id')->count()],
            ['Listings without creator', DB::table('job_listings')->whereNull('created_by')->count()],
            ['Listings without category', DB::table('job_listings')->whereNull('category_id')->count()],
            ['Listings without location', DB::table('job_listings')->whereNull('location_id')->count()],
            ['Legacy CVs without resume metadata', DB::table('job_applications')->whereNotNull('cv_path')->whereNull('resume_id')->count()],
            ['Applications without candidate profile', DB::table('job_applications as a')
                ->leftJoin('candidate_profiles as p', 'p.user_id', '=', 'a.user_id')
                ->whereNull('p.id')->count()],
        ]);

        $orphans = 0;
        foreach ([
            ['job_listings', 'employer_id', 'employers'],
            ['job_listings', 'company_id', 'companies'],
            ['job_listings', 'created_by', 'users'],
            ['job_listings', 'category_id', 'categories'],
            ['job_listings', 'location_id', 'locations'],
            ['employers', 'user_id', 'users'],
            ['job_applications', 'job_id', 'job_listings'],
            ['job_applications', 'user_id', 'users'],
            ['job_applications', 'resume_id', 'resumes'],
            ['company_memberships', 'company_id', 'companies'],
            ['company_memberships', 'user_id', 'users'],
            ['candidate_profiles', 'user_id', 'users'],
            ['candidate_profiles', 'location_id', 'locations'],
            ['resumes', 'candidate_profile_id', 'candidate_profiles'],
            ['candidate_skills', 'candidate_profile_id', 'candidate_profiles'],
            ['candidate_skills', 'skill_id', 'skills'],
        ] as [$child, $column, $parent]) {
            $count = DB::table($child.' as c')->leftJoin($parent.' as p', 'c.'.$column, '=', 'p.id')
                ->whereNotNull('c.'.$column)->whereNull('p.id')->count();
            if ($count > 0) {
                $this->error("Orphaned {$child}.{$column}: {$count}");
                $orphans += $count;
            }
        }

        if (Schema::hasColumn('employers', 'company_id')) {
            $mappingOrphans = DB::table('employers as e')->leftJoin('companies as c', 'c.id', '=', 'e.company_id')
                ->whereNotNull('e.company_id')->whereNull('c.id')->count();
            if ($mappingOrphans) {
                $this->error("Orphaned employers.company_id: {$mappingOrphans}");
                $orphans += $mappingOrphans;
            }
        }

        $resumeMismatch = DB::table('job_applications as a')
            ->join('resumes as r', 'r.id', '=', 'a.resume_id')
            ->join('candidate_profiles as p', 'p.id', '=', 'r.candidate_profile_id')
            ->whereColumn('a.user_id', '!=', 'p.user_id')->count();
        $this->line('Resume ownership mismatches: '.$resumeMismatch);

        if ($duplicateGroups > 0) {
            $this->warn('First 20 duplicate job/user pairs (review; do not delete automatically):');
            $this->table(['job_id', 'user_id', 'total'], (clone $duplicates)->orderBy('job_id')
                ->orderBy('user_id')->limit(20)->get()->map(fn ($row) => (array) $row)->all());
        }

        if ($ownerGroups > 0) {
            $this->warn('First 20 duplicate owner IDs:');
            $this->table(['user_id', 'total'], (clone $owners)->orderBy('user_id')
                ->limit(20)->get()->map(fn ($row) => (array) $row)->all());
        }

        $invalidMemberships = DB::table('company_memberships')
            ->whereNotIn('role', array_column(MembershipRole::cases(), 'value'))
            ->orWhereNotIn('status', array_column(MembershipStatus::cases(), 'value'))->count();
        $this->line('Invalid membership roles/statuses: '.$invalidMemberships);

        if ($duplicateGroups || $ownerGroups || $orphans || $resumeMismatch || $invalidMemberships) {
            $this->error('Blocking integrity issues found. Back up and resolve explicitly.');

            return self::FAILURE;
        }

        $this->info('No blocking issues found in this audit. Nullable legacy mappings still require Phase 3 review.');

        return self::SUCCESS;
    }

    private function groupCount(Builder $query): int
    {
        return DB::query()->fromSub($query, 'duplicates')->count();
    }
}