<?php

namespace App\Support\Content;

use App\Contracts\Content\Snapshotable;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;

/**
 * The record types whose revisions can be compared and restored, by the type
 * key used in the admin routes.
 */
final class SnapshotSubjects
{
    /**
     * @var array<string, class-string<Snapshotable&Model>>
     */
    public const array MAP = [
        'service' => Service::class,
        'faq' => Faq::class,
        'menu-item' => MenuItem::class,
        'home-section' => HomeSection::class,
    ];

    /**
     * The record of the given type, or 404 for an unknown type or a record
     * that does not exist.
     */
    public static function resolve(string $type, int $id): Snapshotable&Model
    {
        $class = self::MAP[$type] ?? null;

        abort_if($class === null, 404);

        /** @var (Snapshotable&Model)|null $record */
        $record = $class::query()->find($id);

        abort_if($record === null, 404);

        return $record;
    }
}
