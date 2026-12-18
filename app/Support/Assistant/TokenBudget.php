<?php

namespace App\Support\Assistant;

use App\Actions\Assistant\Exceptions\AssistantBudgetExceeded;
use Illuminate\Support\Facades\Cache;

/**
 * The monthly token budget shared by every assistant feature: input and
 * output tokens of all features together, counted in the cache store (not a
 * billing source of truth).
 */
class TokenBudget
{
    /**
     * Keep the monthly counter a little longer than a month.
     */
    private const int TTL_SECONDS = 40 * 24 * 3600;

    /**
     * The counter of the current month.
     */
    public function key(): string
    {
        return 'assistant:tokens:'.now()->format('Y-m');
    }

    /**
     * Whether the budget of the current month is used up.
     *
     * @throws AssistantBudgetExceeded
     */
    public function ensureAvailable(): void
    {
        if ((int) Cache::get($this->key(), 0) >= (int) config('assistant.monthly_token_budget')) {
            throw new AssistantBudgetExceeded;
        }
    }

    /**
     * Add the tokens one run used to the counter of the current month.
     */
    public function record(int $tokens): void
    {
        Cache::add($this->key(), 0, self::TTL_SECONDS);
        Cache::increment($this->key(), $tokens);
    }

    /**
     * Take the tokens of a run that is about to start out of the budget of
     * the current month. The counter is raised first and lowered again when
     * the reservation does not fit, so runs that start at the same moment
     * cannot together spend more than the budget.
     *
     * @return bool False when the reservation does not fit in the budget.
     */
    public function reserve(int $tokens): bool
    {
        $key = $this->key();

        Cache::add($key, 0, self::TTL_SECONDS);

        if ((int) Cache::increment($key, $tokens) > (int) config('assistant.monthly_token_budget')) {
            Cache::decrement($key, $tokens);

            return false;
        }

        return true;
    }

    /**
     * Replace a reservation with the tokens the run really used.
     */
    public function settle(int $reserved, int $actual): void
    {
        $key = $this->key();

        Cache::add($key, 0, self::TTL_SECONDS);
        Cache::increment($key, $actual - $reserved);
    }
}
