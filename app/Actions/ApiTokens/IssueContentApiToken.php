<?php

namespace App\Actions\ApiTokens;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\ApiAbility;
use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/**
 * Issue an expiring token for the content API and audit it. Without
 * `$publish` the token can only write drafts.
 */
class IssueContentApiToken
{
    public const int DEFAULT_DAYS = 90;

    public const int MAX_DAYS = 365;

    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(User $owner, ?User $actor, bool $publish = false, int $days = self::DEFAULT_DAYS, string $name = 'content-api'): NewAccessToken
    {
        $abilities = [ApiAbility::ArticlesWrite->value, ...($publish ? [ApiAbility::ArticlesPublish->value] : [])];

        return DB::transaction(function () use ($owner, $actor, $abilities, $days, $name): NewAccessToken {
            $token = $owner->createToken($name, $abilities, now()->addDays($days));

            $this->audit->handle(AuditAction::ApiTokenIssued, $owner, $actor, [
                'abilities' => RecordAuditEvent::change(null, implode(', ', $abilities)),
                'expires_at' => RecordAuditEvent::change(null, $token->accessToken->expires_at?->toIso8601String()),
            ]);

            return $token;
        });
    }
}
