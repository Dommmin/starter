<?php

namespace App\Support\DemoContent;

use App\Contracts\DemoContent\DemoContentProvider;
use App\Models\NotFoundLog;
use App\Models\User;
use Database\Seeders\FeatureShowcaseSeeder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Sample 404 entries of {@see FeatureShowcaseSeeder}. A real hit on such a
 * path changes the entry, so it is then kept.
 */
class DemoNotFoundLogs implements DemoContentProvider
{
    public function label(): string
    {
        return '404 entries';
    }

    public function resetsInsteadOfDeleting(): bool
    {
        return false;
    }

    public function records(): array
    {
        return array_values(NotFoundLog::query()
            ->whereIn('path', array_keys(FeatureShowcaseSeeder::NOT_FOUND))
            ->orderBy('id')
            ->get()
            ->all());
    }

    public function isModifiedSinceSeed(Model $record): bool
    {
        $log = $this->log($record);

        return $log->hits !== FeatureShowcaseSeeder::NOT_FOUND[$log->path][0];
    }

    public function describe(Model $record): string
    {
        return $this->log($record)->path;
    }

    public function delete(Model $record, User $actor): void
    {
        $this->log($record)->delete();
    }

    private function log(Model $record): NotFoundLog
    {
        if (! $record instanceof NotFoundLog) {
            throw new InvalidArgumentException('Expected a 404 entry.');
        }

        return $record;
    }
}
