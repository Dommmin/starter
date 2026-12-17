<?php

namespace App\Console\Commands;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('content-api:revoke {email : Account whose tokens are deleted}')]
#[Description('Delete all API tokens of an account')]
class RevokeContentApiTokensCommand extends Command
{
    public function handle(RecordAuditEvent $audit): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No account with this email.');

            return self::FAILURE;
        }

        $count = $user->tokens()->delete();

        if ($count > 0) {
            $audit->handle(AuditAction::ApiTokenRevoked, $user, null, ['tokens' => RecordAuditEvent::change($count, 0)]);
        }

        $this->info("Revoked tokens: {$count}.");

        return self::SUCCESS;
    }
}
