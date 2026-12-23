<?php

namespace App\Console\Commands;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Category;
use App\Models\Company;
use App\Models\Employer;
use App\Models\Job;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MigrateLegacyCompanyOwnership extends Command
{
    protected $signature = 'jobs:migrate-company-ownership
        {--apply : Persist reviewed mappings}
        {--employer= : Restrict to one legacy employer ID}
        {--company= : Explicit existing company ID, requires --employer}
        {--new-company : Explicitly create separate company for reviewed employer, requires --employer}';

    protected $description = 'Audit and backfill legacy company ownership without deleting recruitment records';

    public function handle(): int
    {
        $employerId = $this->option('employer');
        $companyId = $this->option('company');
        foreach ([$employerId, $companyId] as $id) {
            if ($id !== null && (!ctype_digit((string) $id) || (int) $id < 1)) {
                $this->error('IDs must be positive integers.');
                return self::FAILURE;
            }
        }
        $newCompany = (bool) $this->option('new-company');
        if ($newCompany && ($employerId === null || $companyId !== null)) {
            $this->error('--new-company requires --employer and cannot be combined with --company.');
            return self::FAILURE;
        }
        if ($companyId !== null && $employerId === null) {
            $this->error('--company requires --employer.');
            return self::FAILURE;
        }
        if ($employerId !== null && !Employer::whereKey($employerId)->exists()) {
            $this->error('Legacy employer not found.');
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $unresolved = 0;
        $query = Employer::query()->when($employerId !== null, fn ($q) => $q->whereKey($employerId));
        $query->select('id')->chunkById(200, function ($employers) use ($apply, $companyId, $newCompany, &$unresolved) {
            foreach ($employers as $row) {
                $result = DB::transaction(function () use ($row, $apply, $companyId, $newCompany) {
                    $employer = Employer::query()->lockForUpdate()->findOrFail($row->id);
                    return $this->map($employer, $companyId === null ? null : (int) $companyId, $apply, $newCompany);
                });
                $this->line("Employer {$row->id}: {$result[1]}");
                if (!$result[0]) {
                    $unresolved++;
                }
            }
        });

        // Report unresolved jobs even when existing company IDs were pre-populated.
        $remaining = Job::withTrashed()->whereNotIn('id', Job::withTrashed()->tenantResolved()->select('job_listings.id'))->count();
        $missingCreators = Job::withTrashed()->whereNull('created_by')->count();
        $this->line("Unresolved employers in selection: {$unresolved}; unresolved jobs globally: {$remaining}; missing creators: {$missingCreators}");
        if (!$apply) {
            $this->info('Dry run only. Review the output, then repeat with --apply.');
        }

        return $unresolved || ($apply && $remaining && $employerId === null) ? self::FAILURE : self::SUCCESS;
    }

    private function map(Employer $employer, ?int $explicitCompany, bool $apply, bool $newCompany): array
    {
        $jobs = Job::withTrashed()->where('employer_id', $employer->id);
        $linked = (clone $jobs)->whereNotNull('company_id')->distinct()->pluck('company_id')->map(fn ($id) => (int) $id)->all();
        $known = $employer->company_id === null ? null : (int) $employer->company_id;
        if ($explicitCompany !== null && $known !== null && $explicitCompany !== $known) {
            return [false, 'existing mapping differs; no reassignment permitted'];
        }
        $target = $known ?? $explicitCompany ?? (count($linked) === 1 ? $linked[0] : null);
        if ($newCompany && $known === null && $linked) {
            return [false, 'pre-linked jobs exist; review their company IDs first'];
        }
        if (count($linked) > 1 || ($linked && $linked[0] !== $target)) {
            return [false, 'conflicting job company IDs; review individual records'];
        }

        // An already approved mapping is never used to grant or reactivate membership.
        if ($known === null && $employer->user_id === null) {
            return [false, 'missing legacy owner; operator review required'];
        }

        if ($target !== null) {
            $company = Company::query()->find($target);
            if (!$company) {
                return [false, 'target company missing'];
            }
            if ($known === null && !$company->memberships()
                ->where('user_id', $employer->user_id)
                ->where('role', MembershipRole::Owner->value)
                ->where('status', MembershipStatus::Active->value)->exists()) {
                return [false, 'existing company requires independently verified active owner membership'];
            }
        } else {
            // A name match is evidence of ambiguity, NEVER evidence of identity.
            if (trim($employer->company_name) === ''
                || (!$newCompany && (Company::whereRaw('LOWER(name) = ?', [Str::lower(trim($employer->company_name))])->exists()
                    || DB::table('company_memberships')->where('user_id', $employer->user_id)->exists()))) {
                return [false, 'possible existing company; specify verified --company after review'];
            }
            if (!$apply) {
                return [true, 'would create isolated company and owner membership; jobs: '.$jobs->count()];
            }
            $company = Company::create([
                'name' => $employer->company_name,
                'slug' => 'legacy-'.$employer->id.'-'.Str::uuid(),
            ]);
            $company->users()->attach($employer->user_id, [
                'role' => MembershipRole::Owner->value,
                'status' => MembershipStatus::Active->value,
            ]);
        }

        if (!$apply) {
            return [true, 'would map to company '.$company->id.'; jobs: '.$jobs->count()];
        }

        $employer->company()->associate($company);
        $employer->save();
        (clone $jobs)->whereNull('company_id')->toBase()->update(['company_id' => $company->id]);
        // Legacy write path only permitted the employer owner to create jobs.
        // Preserve existing creator IDs; unknown/ownerless records remain unknown.
        if ($employer->user_id !== null) {
            (clone $jobs)->whereNull('created_by')->toBase()->update(['created_by' => $employer->user_id]);
        }

        // Only exact, supported legacy categories have an unambiguous mapping.
        foreach (Job::$categories as $name) {
            $category = Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
            if ($category->name === $name) {
                (clone $jobs)->whereNull('category_id')->where('category', $name)->toBase()->update(['category_id' => $category->id]);
            }
        }

        return [true, 'mapped to company '.$company->id.'; jobs: '.$jobs->count()];
    }
}