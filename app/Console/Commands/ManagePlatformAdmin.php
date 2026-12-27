<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ManagePlatformAdmin extends Command
{
    protected $signature = 'users:platform-admin {user : Existing user ID}
        {--revoke : Remove platform administration}
        {--apply : Persist the reviewed change}';

    protected $description = 'Grant or revoke platform administration through trusted operator access only';

    public function handle(): int
    {
        $id = (string) $this->argument('user');
        if (!ctype_digit($id) || (int) $id < 1) {
            $this->error('A positive user ID is required.');
            return self::FAILURE;
        }

        $grant = !$this->option('revoke');
        $apply = (bool) $this->option('apply');

        return DB::transaction(function () use ($id, $grant, $apply) {
            $user = User::query()->lockForUpdate()->find($id);
            if (!$user || ($grant && !$user->hasVerifiedEmail())) {
                $this->error('User must exist; granting also requires verified email.');
                return self::FAILURE;
            }

            $this->line(($grant ? 'Grant' : 'Revoke').' platform administration for user '.$user->id);
            if (!$apply) {
                $this->info('Dry run only. Review the user ID before repeating with --apply.');
                return self::SUCCESS;
            }

            $user->forceFill(['is_platform_admin' => $grant])->saveOrFail();
            if ($user->wasChanged('is_platform_admin')) {
                \App\Services\AuditTrail::record(null, null, $grant ? 'platform_admin.granted' : 'platform_admin.revoked', 'user', $user->id, [], 'platform');
            }
            Log::notice('Platform administration changed by CLI operator', [
                'user_id' => $user->id,
                'granted' => $grant,
            ]);

            return self::SUCCESS;
        });
    }
}