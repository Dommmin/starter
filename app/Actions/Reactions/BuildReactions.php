<?php

namespace App\Actions\Reactions;

use App\Data\Reactions\ReactionData;
use App\Enums\ReactionTarget;
use App\Models\User;
use App\Repositories\Reactions\ReactionRepository;
use App\Services\Localization\LocalizedUrlGenerator;

class BuildReactions
{
    public function __construct(
        private readonly ReactionRepository $reactions,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * @param  array<int, array{0: string, 1: array<string, mixed>}>  $targets  Target id => vote route name and its parameters.
     * @return array<int, ReactionData>
     */
    public function handle(ReactionTarget $target, array $targets, ?User $viewer, string $locale): array
    {
        $summaries = $this->reactions->summaries($target, array_keys($targets), $viewer);
        $verified = $viewer !== null && $viewer->hasVerifiedEmail();
        $signInUrl = match (true) {
            $viewer === null => $this->urls->url('login', [], $locale),
            ! $verified => $this->urls->url('verification.notice', [], $locale),
            default => null,
        };

        $data = [];
        foreach ($targets as $id => [$route, $parameters]) {
            $data[$id] = new ReactionData(
                ...$summaries[$id],
                url: $verified ? $this->urls->url($route, $parameters, $locale) : null,
                signInUrl: $signInUrl,
            );
        }

        return $data;
    }
}
