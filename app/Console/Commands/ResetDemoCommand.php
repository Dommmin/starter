<?php

namespace App\Console\Commands;

use App\Actions\Demo\RebuildDemoDatabase;
use App\Models\User;
use Database\Seeders\DemoContent;
use Database\Seeders\DemoSet;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('demo:reset')]
#[Description('Rebuild the public demo database with fresh sample content (only when APP_DEMO is on)')]
class ResetDemoCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RebuildDemoDatabase $rebuild): int
    {
        if (! config('demo.enabled')) {
            $this->error('demo:reset runs only on the public demo (APP_DEMO=true). Nothing was changed.');

            return self::FAILURE;
        }

        try {
            DemoSet::seeder();
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage().' Nothing was changed.');

            return self::FAILURE;
        }

        $exitCode = $rebuild->handle($this->output);

        if ($exitCode !== self::SUCCESS) {
            $this->error("The demo database was not rebuilt (migrate:fresh exited with code {$exitCode}).");

            return self::FAILURE;
        }

        if (! User::query()->where('email', DemoContent::USER_EMAIL)->exists()) {
            $this->error('The demo was rebuilt, but the demo administrator is missing; the one-click sign-in will not work.');

            return self::FAILURE;
        }

        // Seeders run without model events, so nothing emptied the caches.
        $this->callSilent('cache:clear');
        $this->callSilent('responsecache:clear');

        $this->info('The demo was reset.');

        return self::SUCCESS;
    }
}
