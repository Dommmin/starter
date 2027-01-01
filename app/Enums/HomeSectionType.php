<?php

namespace App\Enums;

use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\FaqContentData;
use App\Data\Home\FeaturesContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\LatestArticlesContentData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PricingContentData;
use App\Data\Home\ServicesContentData;
use App\Data\Home\SwitcherContentData;
use App\Data\Home\TeamContentData;
use App\Data\Home\TestimonialsContentData;
use Spatie\LaravelData\Data;

/**
 * Closed set of home page section types. Each public locale has exactly one
 * section of every type (unique locale + type); declaration order is the
 * default order of a new locale.
 */
enum HomeSectionType: string
{
    case Hero = 'hero';
    case Services = 'services';
    case Features = 'features';
    case Portfolio = 'portfolio';
    case Team = 'team';
    case Pricing = 'pricing';
    case Testimonials = 'testimonials';
    case LatestArticles = 'latest_articles';
    case Faq = 'faq';
    case Contact = 'contact';
    case Cta = 'cta';
    case Switcher = 'switcher';

    /**
     * False when the module that provides the content is turned off.
     */
    public function isAvailable(): bool
    {
        return $this !== self::Faq || Module::Faq->isEnabled();
    }

    /**
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $type): bool => $type->isAvailable()));
    }

    /**
     * Stable anchor id of the rendered section (navigation contract).
     */
    public function anchor(): HomeSectionAnchor
    {
        return match ($this) {
            self::Hero => HomeSectionAnchor::Hero,
            self::Features => HomeSectionAnchor::Features,
            self::Faq => HomeSectionAnchor::Faq,
            self::Testimonials => HomeSectionAnchor::Testimonials,
            self::LatestArticles => HomeSectionAnchor::LatestArticles,
            self::Contact => HomeSectionAnchor::Contact,
            self::Cta => HomeSectionAnchor::Cta,
            self::Portfolio => HomeSectionAnchor::Portfolio,
            self::Team => HomeSectionAnchor::Team,
            self::Pricing => HomeSectionAnchor::Pricing,
            self::Services => HomeSectionAnchor::Services,
            self::Switcher => HomeSectionAnchor::Switcher,
        };
    }

    /**
     * Closed content schema stored in `home_sections.content`.
     *
     * @return class-string<Data>
     */
    public function contentClass(): string
    {
        return match ($this) {
            self::Hero => HeroContentData::class,
            self::Features => FeaturesContentData::class,
            self::Faq => FaqContentData::class,
            self::Testimonials => TestimonialsContentData::class,
            self::LatestArticles => LatestArticlesContentData::class,
            self::Contact => ContactContentData::class,
            self::Cta => CtaContentData::class,
            self::Portfolio => PortfolioContentData::class,
            self::Team => TeamContentData::class,
            self::Pricing => PricingContentData::class,
            self::Services => ServicesContentData::class,
            self::Switcher => SwitcherContentData::class,
        };
    }

    /**
     * Default position (1-based) of the type in a new locale.
     */
    public function defaultPosition(): int
    {
        return (int) array_search($this, self::cases(), true) + 1;
    }
}
