<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use InvalidArgumentException;

/**
 * The demo set selected for this installation (`config('demo.seeder')`): a
 * key of the closed list `config('demo.seeders')`, never a class name or a
 * path taken from the environment.
 */
final class DemoSet
{
    /**
     * Class of the selected set seeder; null when no set is selected.
     *
     * @return class-string<Seeder>|null
     *
     * @throws InvalidArgumentException When the key is not on the list.
     */
    public static function seeder(): ?string
    {
        $key = config('demo.seeder');

        if ($key === null || $key === '') {
            return null;
        }

        /** @var array<string, mixed> $seeders */
        $seeders = (array) config('demo.seeders', []);
        $class = is_string($key) ? ($seeders[$key] ?? null) : null;

        if (! is_string($class) || ! is_subclass_of($class, Seeder::class)) {
            $known = $seeders === [] ? 'none' : implode(', ', array_keys($seeders));

            throw new InvalidArgumentException(sprintf(
                'Unknown demo set [%s]. Known sets: %s.',
                is_scalar($key) ? (string) $key : gettype($key),
                $known,
            ));
        }

        return $class;
    }
}
