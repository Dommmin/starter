<?php

namespace App\Support\Contact;

/**
 * Where the sender of a contact message came from, as reported by their
 * browser. Untrusted input: a value that does not fit is dropped, it never
 * rejects the message. Paths lose their query and fragment, a referrer is
 * reduced to its host.
 */
final readonly class LeadSource
{
    private const int MAX_PATH = 255;

    private const int MAX_UTM = 100;

    /** A local path: one leading slash, no spaces or control characters. */
    private const string PATH = '#^/(?!/)[^\p{C}\s\\\\<>"]*$#u';

    /** Paths whose address is itself a credential. */
    private const string SECRET_PATH = '#/(shared-preview|reset-password|newsletter-subscriptions|email/verify)(/|$)#';

    /** No `@`, so an e-mail address put into a campaign link is not kept. */
    private const string UTM = '/^[\p{L}\p{N} _.+~:|-]+$/u';

    private function __construct(
        public ?string $page = null,
        public ?string $landing = null,
        public ?string $referrer = null,
        public ?string $utmSource = null,
        public ?string $utmMedium = null,
        public ?string $utmCampaign = null,
    ) {}

    public static function fromInput(mixed $input, string $ownHost): self
    {
        if (! is_array($input)) {
            return new self;
        }

        return new self(
            page: self::path($input['page'] ?? null),
            landing: self::path($input['landing'] ?? null),
            referrer: self::host($input['referrer'] ?? null, $ownHost),
            utmSource: self::utm($input['utm_source'] ?? null),
            utmMedium: self::utm($input['utm_medium'] ?? null),
            utmCampaign: self::utm($input['utm_campaign'] ?? null),
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toColumns(): array
    {
        return [
            'source_page' => $this->page,
            'source_landing' => $this->landing,
            'source_referrer' => $this->referrer,
            'source_utm_source' => $this->utmSource,
            'source_utm_medium' => $this->utmMedium,
            'source_utm_campaign' => $this->utmCampaign,
        ];
    }

    private static function path(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $path = substr($value, 0, strcspn($value, '?#'));

        return mb_strlen($path) <= self::MAX_PATH
            && preg_match(self::PATH, $path) === 1
            && preg_match(self::SECRET_PATH, $path) !== 1
                ? $path
                : null;
    }

    private static function host(mixed $value, string $ownHost): ?string
    {
        if (! is_string($value) || preg_match('#^https?://#i', $value) !== 1) {
            return null;
        }

        $host = self::withoutWww((string) parse_url($value, PHP_URL_HOST));

        return preg_match('/^[a-z0-9.-]{1,253}$/D', $host) === 1 && $host !== self::withoutWww($ownHost)
            ? $host
            : null;
    }

    private static function withoutWww(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function utm(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return mb_strlen($value) <= self::MAX_UTM && preg_match(self::UTM, $value) === 1 ? $value : null;
    }
}
