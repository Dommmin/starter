<?php

namespace App\Actions\Auth;

use App\Enums\SocialLoginOutcome;
use App\Models\User;

final readonly class SocialLoginResult
{
    public function __construct(
        public SocialLoginOutcome $outcome,
        public ?User $user = null,
    ) {}
}
