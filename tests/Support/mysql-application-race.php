<?php

// Explicit opt-in standalone integration harness; never run on production.
// See docs/phase-4/phase-4-task-3.md for isolated DB requirements.

use App\Actions\JobLifecycle;
use App\Actions\SubmitJobApplication;
use App\Exceptions\DuplicateApplicationException;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CvStorageService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('JOBPORTAL_MYSQL_RACE_TEST') !== '1' || !$app->environment('testing')
    || DB::getDriverName() !== 'mysql'
    || !str_ends_with(DB::connection()->getDatabaseName(), '_race_test')
    || !function_exists('pcntl_fork') || $app->configurationIsCached()) {
    fwrite(STDERR, "Require explicit opt-in, APP_ENV=testing, uncached config, MySQL *_race_test and pcntl.\n");
    exit(1);
}

if (DB::table('job_listings')->exists() || DB::table('job_applications')->exists()
    || DB::table('pending_cv_uploads')->exists()) {
    fwrite(STDERR, "Require an empty freshly migrated disposable database.\n");
    exit(1);
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function waitFor(string $path): void
{
    $until = microtime(true) + 15;
    while (!is_file($path)) {
        if (microtime(true) > $until) {
            throw new RuntimeException('Timed out waiting for worker barrier.');
        }
        usleep(20000);
    }
}

$work = sys_get_temp_dir().'/jobportal-race-'.bin2hex(random_bytes(10));
File::makeDirectory($work, 0700);
config(['filesystems.disks.private.root' => $work.'/private']);
Storage::forgetDisk('private');

// Each child starts with NO inherited open PDO. File barrier is after upload
// and before acquiring the application transaction/job lock.
function spawnSubmit(int $jobId, int $candidateId, string $work, string $name, string $release): int
{
    DB::purge();
    $pid = pcntl_fork();
    check($pid >= 0, 'Fork failed.');
    if ($pid !== 0) {
        return $pid;
    }

    try {
        DB::purge();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 8');
        app()->instance(CvStorageService::class, new class($work, $name, $release) extends CvStorageService {
            public function __construct(private string $work, private string $name, private string $release) {}
            public function upload(UploadedFile $file, int $jobId): string
            {
                $path = parent::upload($file, $jobId);
                touch($this->work.'/'.$this->name.'.ready');
                waitFor($this->release);
                return $path;
            }
        });
        app(SubmitJobApplication::class)->execute(
            User::findOrFail($candidateId), Job::findOrFail($jobId),
            ['expected_salary' => 50000],
            UploadedFile::fake()->create('resume.pdf', 20, 'application/pdf'),
        );
        $result = 'submitted';
    } catch (DuplicateApplicationException) {
        $result = 'duplicate';
    } catch (\Illuminate\Auth\Access\AuthorizationException) {
        $result = 'closed';
    } catch (Throwable $exception) {
        $result = 'unexpected: '.$exception::class;
    }
    file_put_contents($work.'/'.$name.'.result', $result);
    DB::disconnect();
    exit(0);
}

$children = [];
try {
    $owner = User::factory()->create();
    $employer = Employer::factory()->for($owner)->create();
    $candidate = User::factory()->create();
    $job = Job::factory()->for($employer)->create();
    $release = $work.'/duplicate.release';
    $children[] = spawnSubmit($job->id, $candidate->id, $work, 'first', $release);
    $children[] = spawnSubmit($job->id, $candidate->id, $work, 'second', $release);
    waitFor($work.'/first.ready');
    waitFor($work.'/second.ready');
    touch($release);
    foreach (['first', 'second'] as $name) {
        waitFor($work.'/'.$name.'.result');
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
    }
    $children = [];
    $results = [file_get_contents($work.'/first.result'), file_get_contents($work.'/second.result')];
    sort($results);
    check($results === ['duplicate', 'submitted'], 'Expected one winner and one duplicate.');
    check(JobApplication::where('job_id', $job->id)->count() === 1, 'Unexpected application count.');
    check(DB::table('application_status_histories')->count() === 1, 'Expected one initial history.');
    check(DB::table('pending_cv_uploads')->count() === 0, 'Leaked intent after duplicate race.');
    check(count(Storage::disk('private')->allFiles('cvs')) === 1, 'Leaked or missing CV after duplicate race.');
    echo "PASS simultaneous application submissions\n";

    $jobToClose = Job::factory()->for($employer)->create();
    $release = $work.'/close.release';
    $children[] = spawnSubmit($jobToClose->id, $candidate->id, $work, 'close', $release);
    waitFor($work.'/close.ready');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 8');
    DB::transaction(function () use ($owner, $jobToClose, $release) {
        Job::query()->lockForUpdate()->findOrFail($jobToClose->id);
        // Release child towards the contested row while parent holds the lock.
        touch($release);
        usleep(300000);
        app(JobLifecycle::class)->close($owner, $jobToClose);
    });
    waitFor($work.'/close.result');
    pcntl_waitpid($children[0], $status);
    $children = [];
    check(file_get_contents($work.'/close.result') === 'closed', 'Submission did not reject closed job.');
    check(JobApplication::where('job_id', $jobToClose->id)->count() === 0, 'Closed job accepted applicant.');
    check(DB::table('pending_cv_uploads')->count() === 0, 'Leaked intent after close race.');
    check(count(Storage::disk('private')->allFiles('cvs')) === 1, 'Leaked or missing CV after close race.');
    echo "PASS concurrent close/apply (close wins)\n";
} finally {
    // Release any workers blocked at a barrier; wait for their bounded timeout.
    touch($work.'/duplicate.release');
    touch($work.'/close.release');
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
    }
    File::deleteDirectory($work);
    DB::disconnect();
    // Dedicated test DB rows intentionally remain for inspection; reset it
    // before reuse. The temporary CV directory is disposable and removed.
}