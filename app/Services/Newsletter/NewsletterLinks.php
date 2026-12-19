<?php

namespace App\Services\Newsletter;

use App\Models\LeadMagnet;
use App\Models\NewsletterSubscriber;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Facades\URL;

/**
 * Signed links of one subscriber, in the subscriber's language. They carry an
 * id, never the address, so no token has to be stored.
 */
class NewsletterLinks
{
    /** Days the confirmation and download links stay valid. */
    public const int VALID_DAYS = 7;

    public function __construct(private readonly LocalizationConfig $config) {}

    public function confirm(NewsletterSubscriber $subscriber): string
    {
        return $this->signed('newsletter.confirm', $subscriber, self::VALID_DAYS);
    }

    /** Without an expiry: every mail ever sent must still let the reader leave. */
    public function unsubscribe(NewsletterSubscriber $subscriber): string
    {
        return $this->signed('newsletter.unsubscribe', $subscriber, null);
    }

    public function download(NewsletterSubscriber $subscriber): string
    {
        return $this->signed('newsletter.download', $subscriber, self::VALID_DAYS);
    }

    public function leadMagnet(NewsletterSubscriber $subscriber, LeadMagnet $magnet): string
    {
        return $this->signed('lead-magnets.download', $subscriber, self::VALID_DAYS, ['magnet' => $magnet->slug]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function signed(string $route, NewsletterSubscriber $subscriber, ?int $days, array $parameters = []): string
    {
        $parameters = ['subscriber' => $subscriber->id, ...$parameters];
        $locale = $subscriber->locale;

        if ($locale !== $this->config->getPublicDefault() && $this->config->isPublicLocale($locale)) {
            $route = "localized.{$route}";
            $parameters = ['locale' => $locale, ...$parameters];
        }

        return URL::signedRoute($route, $parameters, $days === null ? null : now()->addDays($days));
    }
}
