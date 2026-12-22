<?php

namespace App\Services\Content;

use App\Contracts\Content\Snapshotable;
use App\Data\Admin\Revisions\RevisionDiffData;
use App\Data\Admin\Revisions\RevisionDiffFieldData;
use App\Data\Admin\Revisions\RevisionDiffLineData;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * What changed between an earlier revision and the current content, as text:
 * per language the title, summary, description, body and page sections.
 */
class RevisionDiff
{
    public function __construct(
        private readonly ContentSnapshots $snapshots,
        private readonly LineDiff $lines,
    ) {}

    public function handle(Page|Article $record, ContentRevision $revision): RevisionDiffData
    {
        $old = $revision->snapshot;
        $new = $this->snapshots->capture($record);
        $fields = [];

        /** @var array<string, array<string, mixed>> $before */
        $before = $old['translations'] ?? [];
        /** @var array<string, array<string, mixed>> $after */
        $after = $new['translations'] ?? [];

        $locales = array_keys($before + $after);
        sort($locales);

        foreach ($locales as $locale) {
            $was = $before[$locale] ?? [];
            $is = $after[$locale] ?? [];

            foreach (['title', 'excerpt', 'meta_description'] as $field) {
                $fields[] = $this->field($locale, $field, $was[$field] ?? null, $is[$field] ?? null);
            }

            // The Markdown source reads best, but older revisions may not have it.
            $body = isset($was['body_markdown'], $is['body_markdown']) ? 'body_markdown' : 'body';

            $fields[] = $this->field($locale, 'body', $was[$body] ?? null, $is[$body] ?? null);
            $fields[] = $this->field($locale, 'sections', $this->sections($old, $locale), $this->sections($new, $locale));
        }

        $fields[] = $this->field(null, 'layout_mode', $old['layout_mode'] ?? null, $new['layout_mode'] ?? null);

        return new RevisionDiffData(array_values(array_filter($fields)));
    }

    /**
     * Flat comparison of the snapshot keys of a record versioned through
     * {@see Snapshotable}: the fields of the record itself without a locale,
     * the fields of its translations under their language.
     */
    public function handleRecord(Snapshotable&Model $record, ContentRevision $revision): RevisionDiffData
    {
        $old = $revision->snapshot;
        $new = $this->snapshots->capture($record);
        $fields = [];

        foreach (array_keys($old + $new) as $key) {
            if ($key === 'translations') {
                continue;
            }

            $fields[] = $this->field(null, $key, $this->readable($old[$key] ?? null), $this->readable($new[$key] ?? null));
        }

        /** @var array<string, array<string, mixed>> $before */
        $before = $old['translations'] ?? [];
        /** @var array<string, array<string, mixed>> $after */
        $after = $new['translations'] ?? [];

        $locales = array_keys($before + $after);
        sort($locales);

        foreach ($locales as $locale) {
            $was = $before[$locale] ?? [];
            $is = $after[$locale] ?? [];

            foreach (array_keys($was + $is) as $key) {
                $fields[] = $this->field($locale, $key, $this->readable($was[$key] ?? null), $this->readable($is[$key] ?? null));
            }
        }

        return new RevisionDiffData(array_values(array_filter($fields)));
    }

    /**
     * Values of a record snapshot as comparable text: flags and numbers as
     * their own text, a plain map (section content) as one "key: value" line
     * per leaf. A rich text document stays as it is.
     */
    private function readable(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_array($value) && ! isset($value['type'], $value['content'])) {
            $lines = [];

            foreach (Arr::dot($this->normalize($value)) as $key => $leaf) {
                if (is_scalar($leaf) && (string) $leaf !== '') {
                    $lines[] = "{$key}: {$leaf}";
                }
            }

            return implode("\n", $lines);
        }

        return $value;
    }

    private function field(?string $locale, string $field, mixed $old, mixed $new): ?RevisionDiffFieldData
    {
        $old = $this->normalize($old);
        $new = $this->normalize($new);

        if ($old === $new) {
            return null;
        }

        $before = $this->text($old);
        $after = $this->text($new);

        // Equal text with a different value: only the formatting changed.
        $lines = $before === $after ? [] : $this->lines->compare($before, $after);

        return new RevisionDiffFieldData(
            locale: $locale,
            field: $field,
            lines: array_map(static fn (array $line): RevisionDiffLineData => new RevisionDiffLineData($line['type'], $line['text']), $lines),
        );
    }

    /**
     * Give object keys one order (the database may reorder stored JSON) and
     * treat an empty text as no value. Lists keep their order.
     */
    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value === '' ? null : $value;
        }

        $value = array_map($this->normalize(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * Readable lines of a stored value: plain text, a list of lines or an
     * editor document. A change of formatting alone yields equal lines.
     *
     * @return list<string>
     */
    private function text(mixed $value): array
    {
        if (is_string($value)) {
            return $value === '' ? [] : (preg_split('/\R/', $value) ?: []);
        }

        if (! is_array($value)) {
            return [];
        }

        if (array_is_list($value)) {
            return array_values(array_filter($value, is_string(...)));
        }

        return $this->document($value);
    }

    /**
     * One line per block of a Tiptap document.
     *
     * @param  array<array-key, mixed>  $node
     * @return list<string>
     */
    private function document(array $node): array
    {
        $children = array_values(array_filter((array) ($node['content'] ?? []), is_array(...)));

        if ($children === []) {
            $attributes = (array) ($node['attrs'] ?? []);
            $label = $attributes['alt'] ?? $attributes['src'] ?? null;

            return is_string($label) ? ["[{$label}]"] : [];
        }

        if (! collect($children)->contains(static fn (array $child): bool => isset($child['text']))) {
            return array_merge(...array_map($this->document(...), $children));
        }

        $text = implode('', array_map(
            static fn (array $child): string => ($child['type'] ?? null) === 'hardBreak' ? "\n" : (string) ($child['text'] ?? ''),
            $children,
        ));

        return preg_split('/\R/', $text) ?: [];
    }

    /**
     * The page sections of one language as lines.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private function sections(array $snapshot, string $locale): array
    {
        /** @var list<array{locale: string, type: string, enabled: bool, content: array<string, mixed>}> $sections */
        $sections = $snapshot['sections'] ?? [];
        $lines = [];

        foreach ($sections as $section) {
            if ($section['locale'] !== $locale) {
                continue;
            }

            $name = (string) __("admin.homeSections.types.{$section['type']}");
            $lines[] = $section['enabled'] ? "— {$name}" : '— '.$name.' ('.__('admin.revisions.diff.hidden').')';

            foreach (Arr::dot((array) $this->normalize($section['content'])) as $key => $value) {
                if (is_scalar($value) && (string) $value !== '') {
                    foreach (preg_split('/\R/', "{$key}: {$value}") ?: [] as $line) {
                        $lines[] = $line;
                    }
                }
            }
        }

        return $lines;
    }
}
