<?php

namespace App\Enums;

use App\Models\Article;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Tag;
use App\Models\User;

/**
 * Blocks of the panel dashboard. Declaration order is the default order; a
 * widget is offered only to users who may open the list it summarises.
 */
enum DashboardWidget: string
{
    case Attention = 'attention';
    case Kpis = 'kpis';
    case MessagesChart = 'messages_chart';
    case PublishingChart = 'publishing_chart';
    case Pipeline = 'pipeline';
    case TopTags = 'top_tags';
    case NotFound = 'not_found';
    case Activity = 'activity';

    /** Day ranges a chart can show; the first is the default. */
    public const array RANGES = [30, 7, 90];

    public function allowedFor(User $user): bool
    {
        return match ($this) {
            self::Attention => true,
            self::Kpis => $user->can('viewAny', Article::class)
                || $user->can('viewAny', ContactMessage::class)
                || $user->can('viewAny', MediaAsset::class),
            self::MessagesChart => $user->can('viewAny', ContactMessage::class),
            self::PublishingChart => $user->can('viewAny', Article::class),
            self::Pipeline => $user->can('viewAny', Article::class) || $user->can('viewAny', Page::class),
            self::TopTags => $user->can('viewAny', Tag::class),
            self::NotFound => $user->can('viewAny', Redirect::class),
            self::Activity => $user->can('viewAny', AuditLog::class),
        };
    }

    /**
     * Widgets added after the original dashboard stay hidden until chosen.
     */
    public function visibleByDefault(): bool
    {
        return match ($this) {
            self::PublishingChart, self::TopTags, self::NotFound => false,
            default => true,
        };
    }

    /**
     * @return list<int>
     */
    public function ranges(): array
    {
        return match ($this) {
            self::MessagesChart, self::PublishingChart => self::RANGES,
            default => [],
        };
    }
}
