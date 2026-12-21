<?php

namespace App\Support\Assistant;

use App\Models\SiteSetting;

/**
 * Finds contact details in a text the chat wrote (e-mail addresses, phone
 * numbers, postal codes) that no site setting holds: the live settings or the
 * settings proposal of the current change set. The model must not invent
 * them; the result only warns, it never blocks a save.
 */
final class UnverifiedFacts
{
    /** Settings that count as the verified source of contact details. */
    private const array SOURCES = ['contact_email', 'contact_phone', 'postal_code', 'address_line', 'city'];

    private const string EMAIL = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}/';

    private const string POSTAL = '/(?<![\w-])\d{2}-\d{3}(?![\w-])/';

    /** A digit run with spaces, dashes or brackets, not glued to a word, path or time. */
    private const string PHONE = '/(?<![\w\/=.@:#+-])\+?\d[\d ()-]{6,}\d(?![\w:\/@]|[.,]\d)(?!\s?(?:zł|PLN|EUR|USD|€|\$|%))/u';

    private const string DATE = '/(?<!\d)(?:\d{4}-\d{2}-\d{2}|\d{1,2}[.\/-]\d{1,2}[.\/-]\d{4})(?!\d)/';

    /**
     * @param  array<string, mixed>  $proposal  Flat keys of the settings proposal of the current set.
     * @return list<string> The unverified values in the order of appearance, without repeats.
     */
    public static function scan(string $text, SiteSetting $live, array $proposal): array
    {
        $known = self::extract(self::sourceText($live, $proposal));
        $found = [];

        foreach (self::extract($text) as $kind => $values) {
            foreach ($values as $value) {
                if (! self::isKnown($kind, $value, $known[$kind]) && ! in_array($value, $found, true)) {
                    $found[] = $value;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private static function sourceText(SiteSetting $live, array $proposal): string
    {
        $parts = [];

        foreach (self::SOURCES as $key) {
            foreach ([$live->getAttribute($key), $proposal[$key] ?? null] as $value) {
                if (is_scalar($value)) {
                    $parts[] = (string) $value;
                }
            }
        }

        return implode("\n", $parts);
    }

    /**
     * @return array{email: list<string>, phone: list<string>, postal: list<string>}
     */
    private static function extract(string $text): array
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $text)));
        $text = (string) preg_replace('~(?:https?://|www\.)\S+~i', ' ', $text);

        preg_match_all(self::EMAIL, $text, $emails);
        $text = (string) preg_replace(self::EMAIL, ' ', $text);

        preg_match_all(self::POSTAL, $text, $postals);

        $phones = [];

        if (preg_match_all(self::PHONE, $text, $matches) > 0) {
            foreach ($matches[0] as $candidate) {
                $candidate = trim($candidate);
                $digits = strlen((string) preg_replace('/\D/', '', $candidate));
                $shaped = str_starts_with($candidate, '+') || preg_match_all('/[ ()-]/', $candidate) >= 2;

                if ($digits >= 9 && $digits <= 15 && $shaped && ! preg_match(self::DATE, $candidate)) {
                    $phones[] = $candidate;
                }
            }
        }

        return ['email' => $emails[0], 'phone' => $phones, 'postal' => $postals[0]];
    }

    /**
     * @param  list<string>  $known
     */
    private static function isKnown(string $kind, string $value, array $known): bool
    {
        return match ($kind) {
            'email' => in_array(strtolower($value), array_map('strtolower', $known), true),
            'phone' => self::phoneIsKnown(self::digits($value), array_map(self::digits(...), $known)),
            default => in_array($value, $known, true),
        };
    }

    /**
     * @param  list<string>  $known
     */
    private static function phoneIsKnown(string $digits, array $known): bool
    {
        foreach ($known as $other) {
            if ($other === '') {
                continue;
            }

            if ($other === $digits || str_ends_with($other, $digits) || str_ends_with($digits, $other)) {
                return true;
            }
        }

        return false;
    }

    private static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }
}
