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
     * @param  string  $existing  The stored text of the record being edited: values already in it are not new.
     * @return list<string> The unverified values in the order of appearance, without repeats.
     */
    public static function scan(string $text, SiteSetting $live, array $proposal, string $existing = ''): array
    {
        $sources = self::sources($live, $proposal);
        $known = self::extract(implode("\n", $sources).($existing === '' ? '' : "\n".$existing));

        // A phone typed in the settings is trusted as it is: no shape filter.
        if (isset($sources['contact_phone']) && strlen(self::digits($sources['contact_phone'])) >= 6) {
            $known['phone'][] = $sources['contact_phone'];
        }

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
     * The value each source setting will have once the set is published: the
     * proposal when it holds the key (even cleared), else the live value.
     *
     * @param  array<string, mixed>  $proposal
     * @return array<string, string>
     */
    private static function sources(SiteSetting $live, array $proposal): array
    {
        $sources = [];

        foreach (self::SOURCES as $key) {
            $value = array_key_exists($key, $proposal) ? $proposal[$key] : $live->getAttribute($key);

            if (is_scalar($value) && (string) $value !== '') {
                $sources[$key] = (string) $value;
            }
        }

        return $sources;
    }

    /**
     * @return array{email: list<string>, phone: list<string>, postal: list<string>}
     */
    private static function extract(string $text): array
    {
        $text = (string) preg_replace('/```.*?```|`[^`\n]*`/s', ' ', $text);
        $text = (string) preg_replace('/<a\b[^>]*href\s*=\s*["\'](?:tel|mailto|callto):([^"\']+)["\'][^>]*>/i', ' $1 <a>', $text);
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $text)));
        $text = (string) preg_replace('/\b(?:tel|mailto|callto):\s*/i', ' ', $text);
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

                if ($digits >= 9 && $digits <= 15 && $shaped && ! preg_match(self::DATE, $candidate) && ! self::looksLikeOtherNumber($candidate)) {
                    $phones[] = $candidate;
                }
            }
        }

        return ['email' => $emails[0], 'phone' => $phones, 'postal' => $postals[0]];
    }

    /**
     * Year lists, ISBN and NIP have the shape of a phone number but are not one.
     */
    private static function looksLikeOtherNumber(string $candidate): bool
    {
        $groups = preg_split('/[ ()-]+/', ltrim($candidate, '+'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $digits = self::digits($candidate);

        $years = array_filter($groups, fn (string $group): bool => preg_match('/^(?:19|20)\d{2}$/', $group) === 1);

        if ($years !== [] && count($years) === count($groups)) {
            return true;
        }

        if (strlen($digits) === 13 && preg_match('/^97[89]/', $digits) === 1) {
            return true;
        }

        return ! str_starts_with($candidate, '+')
            && array_map('strlen', $groups) === [3, 3, 2, 2];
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
