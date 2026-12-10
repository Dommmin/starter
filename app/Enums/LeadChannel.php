<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How the sender of a contact message reached the site. Derived from the
 * stored source when read, never stored itself.
 */
#[TypeScript]
enum LeadChannel: string
{
    case Campaign = 'campaign';
    case Search = 'search';
    case Social = 'social';
    case Referral = 'referral';
    case Direct = 'direct';

    private const string SEARCH_HOSTS = '/(^|\.)(google\.[a-z.]{2,6}|bing\.com|duckduckgo\.com|search\.yahoo\.com|ecosia\.org|qwant\.com|search\.brave\.com|startpage\.com|yandex\.[a-z]{2,3})$/';

    private const string SOCIAL_HOSTS = '/(^|\.)(facebook\.com|instagram\.com|linkedin\.com|lnkd\.in|t\.co|x\.com|twitter\.com|youtube\.com|tiktok\.com|pinterest\.com|reddit\.com)$/';

    public static function fromSource(?string $referrer, bool $hasCampaign): self
    {
        return match (true) {
            $hasCampaign => self::Campaign,
            $referrer === null => self::Direct,
            preg_match(self::SEARCH_HOSTS, $referrer) === 1 => self::Search,
            preg_match(self::SOCIAL_HOSTS, $referrer) === 1 => self::Social,
            default => self::Referral,
        };
    }
}
