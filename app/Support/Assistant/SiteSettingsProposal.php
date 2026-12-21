<?php

namespace App\Support\Assistant;

use App\Models\SiteSetting;
use App\Services\Localization\LocalizationConfig;

/**
 * The only site settings the chat may propose to change, and the flat keys
 * a proposal is stored under: `site_name`, `social_links.<network>` and
 * `translations.<locale>.<field>` for the texts of one language. Everything
 * else (maintenance, indexing, integrations, theme, keys) is outside the
 * list and refused wherever a key is checked.
 */
final class SiteSettingsProposal
{
    /**
     * Allowed keys; the texts of a language are `translations.<locale>.<name>`
     * for the names in {@see self::TRANSLATED}.
     *
     * @var list<string>
     */
    public const array FIELDS = [
        'site_name',
        'contact_email',
        'contact_phone',
        'address_line',
        'postal_code',
        'city',
        'social_links.facebook',
        'social_links.instagram',
        'social_links.linkedin',
        'social_links.x',
        'social_links.youtube',
        'social_links.tiktok',
        'social_links.github',
    ];

    /** Texts kept per language. */
    public const array TRANSLATED = ['tagline', 'footer_text', 'seo_title', 'seo_description'];

    /**
     * Whether the key is on the allowed list.
     */
    public static function isAllowed(string $key): bool
    {
        if (in_array($key, self::FIELDS, true)) {
            return true;
        }

        $parts = explode('.', $key);

        return count($parts) === 3
            && $parts[0] === 'translations'
            && in_array($parts[2], self::TRANSLATED, true)
            && in_array($parts[1], app(LocalizationConfig::class)->getPublicLocales(), true);
    }

    /**
     * Every allowed key of one language: the shared fields and the texts of
     * the language.
     *
     * @return list<string>
     */
    public static function keys(string $locale): array
    {
        return [
            ...self::FIELDS,
            ...array_map(fn (string $name): string => "translations.{$locale}.{$name}", self::TRANSLATED),
        ];
    }

    /**
     * The live values of every allowed key of one language.
     *
     * @return array<string, string|null>
     */
    public static function live(SiteSetting $settings, string $locale): array
    {
        return self::values($settings, self::keys($locale));
    }

    /**
     * The live values of the given keys; null for a value that is not set.
     *
     * @param  list<string>  $keys
     * @return array<string, string|null>
     */
    public static function values(SiteSetting $settings, array $keys): array
    {
        $translations = $settings->exists
            ? $settings->translations()->get()->keyBy('locale')
            : collect();
        $values = [];

        foreach ($keys as $key) {
            $value = match (true) {
                str_starts_with($key, 'social_links.') => ($settings->social_links ?? [])[substr($key, 13)] ?? null,
                str_starts_with($key, 'translations.') => self::translated($translations->get(explode('.', $key)[1]), explode('.', $key)[2]),
                default => $settings->getAttribute($key),
            };

            $values[$key] = is_scalar($value) ? (string) $value : null;
        }

        return $values;
    }

    private static function translated(mixed $translation, string $field): mixed
    {
        return $translation?->getAttribute($field);
    }
}
