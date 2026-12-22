<?php

namespace App\Support\Audit;

use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The audited record types the admin audit log can filter by and link to:
 * the type key used in the query string, its model, its edit route and the
 * policy ability that route requires.
 */
final class AuditSubjectLinks
{
    /**
     * @var array<string, array{class: class-string<Model>, route: string, ability: string}>
     */
    public const array MAP = [
        'page' => ['class' => Page::class, 'route' => 'admin.pages.edit', 'ability' => 'view'],
        'article' => ['class' => Article::class, 'route' => 'admin.articles.edit', 'ability' => 'view'],
        'service' => ['class' => Service::class, 'route' => 'admin.services.edit', 'ability' => 'update'],
        'faq' => ['class' => Faq::class, 'route' => 'admin.faqs.edit', 'ability' => 'view'],
        'menu-item' => ['class' => MenuItem::class, 'route' => 'admin.navigation.edit', 'ability' => 'view'],
        'home-section' => ['class' => HomeSection::class, 'route' => 'admin.home-sections.edit', 'ability' => 'view'],
    ];

    /** Type key of the site settings in the change log; not an audit log filter. */
    public const string SITE_SETTINGS = 'site-settings';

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
     * Whether a stored `subject_type` is the site settings, which the change
     * log keeps but the audit log filter does not list.
     */
    public static function isSiteSettings(string $subjectClass): bool
    {
        return (new SiteSetting)->getMorphClass() === $subjectClass;
    }

    /**
     * The edit URL of one record, or null when its type is not linked, the
     * record no longer exists or the user may not open it.
     */
    public static function urlFor(string $subjectClass, ?int $subjectId, User $user): ?string
    {
        if (self::isSiteSettings($subjectClass)) {
            return $user->can('view', SiteSetting::class) ? route('admin.site-settings.edit') : null;
        }

        $type = self::typeFor($subjectClass);

        if ($type === null || $subjectId === null) {
            return null;
        }

        $class = self::MAP[$type]['class'];
        $record = $class::query()->find($subjectId);

        return $record === null ? null : self::urlOf($record, $user);
    }

    /**
     * The edit URL of a loaded record of a linked type, or null when the user
     * may not open it.
     */
    public static function urlOf(Model $record, User $user): ?string
    {
        $entry = self::MAP[self::typeFor($record->getMorphClass()) ?? ''] ?? null;

        return $entry !== null && $user->can($entry['ability'], $record) ? route($entry['route'], $record) : null;
    }

    /**
     * The edit URL of every entry's record the user may open, keyed by audit
     * entry id; one query per record type instead of one per entry.
     *
     * @param  iterable<AuditLog>  $logs
     * @return array<int, string|null>
     */
    public static function urls(iterable $logs, User $user): array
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
            $model = new $class;

            foreach ($class::query()->whereKey($ids)->get([$model->getKeyName()]) as $record) {
                $records[$type][(int) $record->getKey()] = $record;
            }
        }

        $urls = [];

        foreach ($subjects as $id => [$type, $subjectId]) {
            $record = $type === null || $subjectId === null ? null : ($records[$type][$subjectId] ?? null);
            $urls[$id] = $record !== null && $user->can(self::MAP[$type]['ability'], $record)
                ? route(self::MAP[$type]['route'], $record)
                : null;
        }

        return $urls;
    }
}
