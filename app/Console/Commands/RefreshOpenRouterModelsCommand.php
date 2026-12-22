<?php

namespace App\Console\Commands;

use App\Support\Assistant\OpenRouterModels;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('assistant:refresh-openrouter-models')]
#[Description('Refresh the cached list of OpenRouter models shown in the AI settings select')]
class RefreshOpenRouterModelsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(OpenRouterModels $models): int
    {
        if (! $models->refresh()) {
            $this->warn('OpenRouter did not answer; the previous model list stays in use.');

            return self::SUCCESS;
        }

        $this->info('The OpenRouter model list was refreshed.');

        return self::SUCCESS;
    }
}
