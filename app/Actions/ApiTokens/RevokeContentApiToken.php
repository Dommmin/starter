<?php

namespace App\Actions\ApiTokens;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Delete one token of the account and audit it. A token of another account is
 * not found.
 */
class RevokeContentApiToken
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function handle(User $owner, int $tokenId): void
    {
        DB::transaction(function () use ($owner, $tokenId): void {
            $owner->tokens()->whereKey($tokenId)->firstOrFail()->delete();

            $this->audit->handle(AuditAction::ApiTokenRevoked, $owner, $owner, ['tokens' => RecordAuditEvent::change(1, 0)]);
        });
    }
}
