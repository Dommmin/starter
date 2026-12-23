<?php

namespace App\Data\Admin\Revisions;

use App\Models\ContentRevision;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class RevisionListItemData extends Data
{
    /**
     * @param  list<string>  $titles  One "locale: title" per stored language.
     * @param  string  $showUrl  Address of the comparison of this version with the saved content.
     * @param  string|null  $restoreUrl  Address that puts this version back on the record; null when the account may not restore it.
     */
    public function __construct(
        public int $id,
        public string $createdAt,
        public ?string $authorName,
        public array $titles,
        public string $showUrl,
        public ?string $restoreUrl,
    ) {}

    public static function fromRevision(ContentRevision $revision, string $showUrl, ?string $restoreUrl): self
    {
        return new self(
            id: $revision->id,
            createdAt: $revision->created_at->toIso8601String(),
            authorName: $revision->author?->name,
            titles: self::titles($revision->snapshot, $revision->subject_type),
            showUrl: $showUrl,
            restoreUrl: $restoreUrl,
        );
    }

    /**
     * The readable names of a version, by the field the record type shows:
     * the name of a service, the question of a FAQ, the label of a menu item,
     * the title of a home section, the title of a page or article translation.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private static function titles(array $snapshot, string $subjectType): array
    {
        return match (class_basename($subjectType)) {
            'Service' => self::serviceTitles($snapshot),
            'Faq' => [self::text($snapshot['question'] ?? null)],
            'MenuItem' => [self::text($snapshot['label'] ?? null)],
            'HomeSection' => [self::homeSectionTitle($snapshot)],
            default => self::translationTitles($snapshot, 'title'),
        };
    }

    /**
     * The name of the record and of every stored translation.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private static function serviceTitles(array $snapshot): array
    {
        $translations = is_array($snapshot['translations'] ?? null) ? $snapshot['translations'] : [];
        $titles = [];

        foreach ($translations as $locale => $translation) {
            $titles[] = strtoupper((string) $locale).': '.self::text(is_array($translation) ? ($translation['name'] ?? null) : null);
        }

        return [self::text($snapshot['name'] ?? null), ...$titles];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private static function translationTitles(array $snapshot, string $field): array
    {
        $translations = is_array($snapshot['translations'] ?? null) ? $snapshot['translations'] : [];
        $titles = [];

        foreach ($translations as $locale => $translation) {
            $titles[] = strtoupper((string) $locale).': '.self::text(is_array($translation) ? ($translation[$field] ?? null) : null);
        }

        return $titles;
    }

    /**
     * The title of the section content, or its type when it has none.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private static function homeSectionTitle(array $snapshot): string
    {
        $content = is_array($snapshot['content'] ?? null) ? $snapshot['content'] : [];

        foreach (['title', 'heading', 'label'] as $field) {
            $value = $content[$field] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return self::text($snapshot['type'] ?? null);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) && $value !== '' ? $value : '—';
    }
}
