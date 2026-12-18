<?php

namespace App\Enums;

/**
 * Closed set of modules that config/modules.php can turn off.
 */
enum Module: string
{
    case Faq = 'faq';
    case Comments = 'comments';
    case Reactions = 'reactions';
    case Newsletter = 'newsletter';
    case LeadMagnets = 'lead_magnets';
    case Search = 'search';
    case ArticleApi = 'article_api';
    case SocialLogin = 'social_login';

    public function isEnabled(): bool
    {
        if (config("modules.{$this->value}") !== true) {
            return false;
        }

        // Materials are delivered by the local list and its double opt-in.
        return $this !== self::LeadMagnets || self::Newsletter->isEnabled();
    }

    /**
     * @return list<string>
     */
    public static function disabled(): array
    {
        $disabled = [];

        foreach (self::cases() as $module) {
            if (! $module->isEnabled()) {
                $disabled[] = $module->value;
            }
        }

        return $disabled;
    }
}
