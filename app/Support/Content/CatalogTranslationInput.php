<?php

namespace App\Support\Content;

use App\Services\Localization\LocalizationConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Input handling shared by the services and projects forms: which languages
 * can carry a translation, which entries count as filled in, and the rules
 * of one translation (the slug is unique per language).
 */
final class CatalogTranslationInput
{
    /**
     * Public languages other than the default one: the record itself holds
     * the default language.
     *
     * @return list<string>
     */
    public static function locales(): array
    {
        $config = app(LocalizationConfig::class);

        return array_values(array_filter(
            $config->getPublicLocales(),
            fn (string $locale): bool => $locale !== $config->getPublicDefault(),
        ));
    }

    /**
     * Drops entries left completely blank (no translation) and derives a
     * blank slug from the name.
     *
     * @param  list<string>  $fields  Text fields of a translation besides the slug.
     * @return array<string, mixed>
     */
    public static function normalize(mixed $translations, array $fields): array
    {
        if (! is_array($translations)) {
            return [];
        }

        $normalized = [];

        foreach ($translations as $locale => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $filled = false;
            foreach ([...$fields, 'slug', ...CatalogSeo::TEXT_FIELDS] as $field) {
                if (! array_key_exists($field, $entry) && in_array($field, CatalogSeo::TEXT_FIELDS, true)) {
                    continue;
                }

                $value = $entry[$field] ?? null;
                $entry[$field] = is_string($value) ? trim($value) : $value;
                $filled = $filled || (is_string($entry[$field]) && $entry[$field] !== '');
            }

            // A rich text body alone makes the entry a translation, so a
            // missing name is reported instead of the body being dropped.
            $filled = $filled || (is_array($entry['body'] ?? null) && $entry['body'] !== []);

            if (! $filled) {
                continue;
            }

            foreach (CatalogSeo::TEXT_FIELDS as $field) {
                if (($entry[$field] ?? null) === '') {
                    $entry[$field] = null;
                }
            }

            if (($entry['slug'] ?? '') === '' && is_string($entry['name'] ?? null)) {
                $entry['slug'] = Str::slug($entry['name']);
            }

            $normalized[$locale] = $entry;
        }

        return $normalized;
    }

    /**
     * @param  class-string<Model>  $model  Translation model.
     * @param  array<string, list<mixed>>  $textRules  Rules of the text fields besides the slug.
     * @return array<string, list<mixed>>
     */
    public static function rules(string $model, string $foreignKey, array $textRules, ?int $recordId): array
    {
        $locales = self::locales();
        $rules = ['translations' => $locales === [] ? ['sometimes', 'array', 'max:0'] : ['sometimes', 'array:'.implode(',', $locales)]];

        foreach ($locales as $locale) {
            $existingId = $recordId === null ? null : $model::query()->where($foreignKey, $recordId)->where('locale', $locale)->value('id');

            foreach ($textRules as $field => $fieldRules) {
                $rules["translations.{$locale}.{$field}"] = ['sometimes', ...$fieldRules];
            }

            $rules["translations.{$locale}.slug"] = [
                'sometimes', 'required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique($model, 'slug')->where('locale', $locale)->ignore($existingId),
            ];
        }

        return $rules;
    }
}
