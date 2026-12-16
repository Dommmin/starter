<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use InvalidArgumentException;
use LogicException;

/**
 * The demo set selected for this installation (`config('demo.seeder')`): a
 * key of the closed list `config('demo.seeders')`, never a class name or a
 * path taken from the environment.
 */
final class DemoSet
{
    /**
     * The closed list of sets: the built-in ones plus every `set.php` one
     * directory below `$directory`, each returning `[key => seeder class]`.
     * A set is added by adding its files, without editing config/demo.php.
     *
     * @param  array<string, class-string<Seeder>>  $builtIn
     * @return array<string, class-string<Seeder>>
     *
     * @throws LogicException When a key is declared twice.
     */
    public static function discover(array $builtIn, string $directory): array
    {
        $sets = $builtIn;

        foreach (glob($directory.'/*/set.php') ?: [] as $file) {
            /** @var array<string, class-string<Seeder>> $declared */
            $declared = require $file;

            foreach ($declared as $key => $seeder) {
                if (isset($sets[$key])) {
                    throw new LogicException("Demo set [{$key}] is declared twice, the second time in {$file}.");
                }

                $sets[$key] = $seeder;
            }
        }

        return $sets;
    }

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
