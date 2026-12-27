<?php

namespace App\Console\Commands;

use App\Exceptions\ExternalServiceException;
use App\Services\Integrations\GitHubProfileClient;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class LookupGitHubProfile extends Command
{
    protected $signature = 'integrations:github-profile {username : Public GitHub username}';

    protected $description = 'Look up a public portfolio profile without storing candidate data';

    public function handle(GitHubProfileClient $client): int
    {
        try {
            $profile = $client->lookup((string) $this->argument('username'));
        } catch (InvalidArgumentException|ExternalServiceException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line($profile['username'].' — '.$profile['profile_url']);

        return self::SUCCESS;
    }
}
