<?php

namespace App\Support\Audit;

use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use Illuminate\Database\Eloquent\Model;

/**
 * The audited record types the admin audit log can filter by and link to:
 * the type key used in the query string, its model and its edit route.
 */
final class AuditSubjectLinks
{
    /**
     * @var array<string, array{class: class-string<Model>, route: string}>
     */
    public const array MAP = [
        'page' => ['class' => Page::class, 'route' => 'admin.pages.edit'],
        'article' => ['class' => Article::class, 'route' => 'admin.articles.edit'],
        'service' => ['class' => Service::class, 'route' => 'admin.services.edit'],
        'faq' => ['class' => Faq::class, 'route' => 'admin.faqs.edit'],
        'menu-item' => ['class' => MenuItem::class, 'route' => 'admin.navigation.edit'],
        'home-section' => ['class' => HomeSection::class, 'route' => 'admin.home-sections.edit'],
    ];

    /**
     * Type keys accepted by the `subject_type` filter.
     *
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::MAP);
    }

    /**
     * The stored `subject_type` of a type key, or null for an unknown key.
     */
    public static function morphClass(string $type): ?string
    {
        $class = self::MAP[$type]['class'] ?? null;

        return $class === null ? null : (new $class)->getMorphClass();
    }

    /**
     * The type key of a stored `subject_type`, or null for a type the audit
     * log does not link.
     */
    public static function typeFor(string $subjectClass): ?string
    {
        foreach (self::MAP as $type => $entry) {
            if ((new $entry['class'])->getMorphClass() === $subjectClass) {
                return $type;
            }
        }

        return null;
    }

    /**
     * The edit URL of the record, or null when the record no longer exists or
     * its type is unknown.
     *
     * @param  string  $subjectType  A type key (`service`) or a stored `subject_type` (`App\Models\Service`).
     */
    public static function url(string $subjectType, ?int $subjectId): ?string
    {
        $entry = self::MAP[$subjectType] ?? self::entryForClass($subjectType);

        if ($entry === null || $subjectId === null) {
            return null;
        }

        $class = $entry['class'];
        $record = $class::query()->find($subjectId);

        return $record === null ? null : route($entry['route'], $record);
    }

    /**
     * The edit URL of every entry's record, keyed by audit entry id; one query
     * per record type instead of one per entry.
     *
     * @param  iterable<AuditLog>  $logs
     * @return array<int, string|null>
     */
    public static function urls(iterable $logs): array
    {
        $subjects = [];
        $idsByType = [];

        foreach ($logs as $log) {
            $type = self::typeFor($log->subject_type);
            $subjects[$log->id] = [$type, $log->subject_id];

            if ($type !== null && $log->subject_id !== null) {
                $idsByType[$type][$log->subject_id] = $log->subject_id;
            }
        }

        $records = [];

        foreach ($idsByType as $type => $ids) {
            $class = self::MAP[$type]['class'];

            foreach ($class::query()->whereKey($ids)->get() as $record) {
                $records[$type][(int) $record->getKey()] = $record;
            }
        }

        $urls = [];

        foreach ($subjects as $id => [$type, $subjectId]) {
            $record = $type === null || $subjectId === null ? null : ($records[$type][$subjectId] ?? null);
            $urls[$id] = $record === null ? null : route(self::MAP[$type]['route'], $record);
        }

        return $urls;
    }

    /**
     * @return array{class: class-string<Model>, route: string}|null
     */
    private static function entryForClass(string $subjectClass): ?array
    {
        $type = self::typeFor($subjectClass);

        return $type === null ? null : self::MAP[$type];
    }
}
