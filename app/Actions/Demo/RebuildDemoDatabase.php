<?php

namespace App\Actions\Demo;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Rebuilds the database of the public demo (`migrate:fresh --seed`) and
 * returns the exit code of that command.
 *
 * Production forbids destructive commands (AppServiceProvider). The demo is
 * the one accepted exception (owner decision D3, 2026-12-15): the ban is
 * lifted for this single call and restored afterwards, so a manual
 * `migrate:fresh` stays forbidden on the demo too.
 *
 * Not final: the command tests replace it with a mock.
 */
class RebuildDemoDatabase
{
    public function handle(?OutputInterface $output = null): int
    {
        if (! config('demo.enabled')) {
            throw new LogicException('The demo database is rebuilt only on the public demo (APP_DEMO=true).');
        }

        DB::prohibitDestructiveCommands(false);

        try {
            return Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true], $output);
        } finally {
            DB::prohibitDestructiveCommands(app()->isProduction());
        }
    }
}
