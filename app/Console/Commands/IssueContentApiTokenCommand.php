<?php

namespace App\Console\Commands;

use App\Actions\ApiTokens\IssueContentApiToken;
use App\Models\Article;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('content-api:token {email : Account that will be the author} {--days=90 : Days until the token expires} {--publish : Also allow publishing and scheduling}')]
#[Description('Issue a token that can write articles through the API')]
class IssueContentApiTokenCommand extends Command
{
    public function handle(IssueContentApiToken $issue): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        $days = (int) $this->option('days');
        $publish = (bool) $this->option('publish');

        if ($user === null || ! $user->canUseContentApi() || ! $user->can('create', Article::class)) {
            $this->error('No verified account with two-factor authentication and this email can write articles.');

            return self::FAILURE;
        }

        if ($publish && ! $user->can('publish', Article::class)) {
            $this->error('This account cannot publish articles.');

            return self::FAILURE;
        }

        if ($days < 1 || $days > IssueContentApiToken::MAX_DAYS) {
            $this->error('--days must be between 1 and '.IssueContentApiToken::MAX_DAYS.'.');

            return self::FAILURE;
        }

        $token = $issue->handle($user, null, $publish, $days);

        $this->info("Token (shown once, expires in {$days} days):");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
