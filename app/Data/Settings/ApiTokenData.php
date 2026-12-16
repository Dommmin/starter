<?php

namespace App\Data\Settings;

use App\Enums\ApiAbility;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Row of the token list; the token itself is never read back.
 */
#[TypeScript]
class ApiTokenData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $canPublish,
        public ?string $createdAt,
        public ?string $lastUsedAt,
        public ?string $expiresAt,
    ) {}

    public static function fromModel(PersonalAccessToken $token): self
    {
        return new self(
            id: (int) $token->getKey(),
            name: $token->name,
            canPublish: $token->can(ApiAbility::ArticlesPublish->value),
            createdAt: $token->created_at?->toIso8601String(),
            lastUsedAt: $token->last_used_at?->toIso8601String(),
            expiresAt: $token->expires_at?->toIso8601String(),
        );
    }
}
