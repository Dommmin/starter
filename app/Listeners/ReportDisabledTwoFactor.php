<?php

namespace App\Listeners;

use App\Enums\SecurityEventType;
use App\Models\User;
use App\Services\Security\SecurityEvents;
use App\Support\Permissions\GrantGuard;
use App\Support\Permissions\PrivilegedPermissions;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class ReportDisabledTwoFactor
{
    public function __construct(
        private readonly SecurityEvents $events,
        private readonly GrantGuard $grantGuard,
    ) {}

    public function handle(TwoFactorAuthenticationDisabled $event): void
    {
        $user = $event->user;

        if (PrivilegedPermissions::among($this->grantGuard->held($user)) === []) {
            return;
        }

        $actor = auth()->user();

        $this->events->record(SecurityEventType::AdminMfaDisabled, ['subject_user_id' => $user->id], $actor instanceof User ? $actor : null);
    }
}
