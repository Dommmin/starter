<?php

namespace App\Enums;

/**
 * Closed set of audited administrative operations.
 */
enum AuditAction: string
{
    case PageCreated = 'page.created';
    case PageUpdated = 'page.updated';
    case PagePublished = 'page.published';
    case PageUnpublished = 'page.unpublished';
    case PageDeleted = 'page.deleted';
    case PageRestored = 'page.restored';
    case PagePurged = 'page.purged';
    case PageDuplicated = 'page.duplicated';
    case PageRevisionRestored = 'page.revision_restored';
    case PagePreviewShared = 'page.preview_shared';
    case ArticleCreated = 'article.created';
    case ArticleUpdated = 'article.updated';
    case ArticlePublished = 'article.published';
    case ArticleUnpublished = 'article.unpublished';
    case ArticleDeleted = 'article.deleted';
    case ArticleRestored = 'article.restored';
    case ArticlePurged = 'article.purged';
    case ArticleDuplicated = 'article.duplicated';
    case ArticleRevisionRestored = 'article.revision_restored';
    case ArticlePreviewShared = 'article.preview_shared';
    case ApiTokenIssued = 'api_token.issued';
    case ApiTokenRevoked = 'api_token.revoked';
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserRoleChanged = 'user.role_changed';
    case UserPermissionChanged = 'user.permission_changed';
    case UserDeleted = 'user.deleted';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case ThemeCreated = 'theme.created';
    case ThemeUpdated = 'theme.updated';
    case ThemeDeleted = 'theme.deleted';
    case MediaUploaded = 'media.uploaded';
    case MediaCleaned = 'media.cleaned';
    case MediaRejected = 'media.rejected';
    case MediaUpdated = 'media.updated';
    case MediaDeleted = 'media.deleted';
    case ResourceExported = 'resource.exported';
    case ResourceImported = 'resource.imported';
    case ResourceDuplicated = 'resource.duplicated';
    case SiteSettingsUpdated = 'site_settings.updated';
    case NavigationItemCreated = 'navigation.item_created';
    case NavigationItemUpdated = 'navigation.item_updated';
    case NavigationItemDeleted = 'navigation.item_deleted';
    case NavigationReordered = 'navigation.reordered';
    case HomeSectionUpdated = 'home_section.updated';
    case HomeSectionToggled = 'home_section.toggled';
    case HomeSectionsReordered = 'home_section.reordered';
    case ContactFormCreated = 'contact_form.created';
    case ContactFormUpdated = 'contact_form.updated';
    case ContactFormDeleted = 'contact_form.deleted';
    case ArticleSeriesCreated = 'article_series.created';
    case ArticleSeriesUpdated = 'article_series.updated';
    case ArticleSeriesDeleted = 'article_series.deleted';
    case LeadMagnetCreated = 'lead_magnet.created';
    case LeadMagnetUpdated = 'lead_magnet.updated';
    case LeadMagnetDeleted = 'lead_magnet.deleted';
    case ArticleCtaCreated = 'article_cta.created';
    case ArticleCtaUpdated = 'article_cta.updated';
    case ArticleCtaDeleted = 'article_cta.deleted';
    case TagCreated = 'tag.created';
    case TagUpdated = 'tag.updated';
    case TagDeleted = 'tag.deleted';
    case RedirectCreated = 'redirect.created';
    case RedirectUpdated = 'redirect.updated';
    case RedirectDeleted = 'redirect.deleted';
    case ServiceCreated = 'service.created';
    case ServiceUpdated = 'service.updated';
    case ServiceDeleted = 'service.deleted';
    case FaqCreated = 'faq.created';
    case FaqUpdated = 'faq.updated';
    case FaqDeleted = 'faq.deleted';
    case FaqDuplicated = 'faq.duplicated';
    case FaqsReordered = 'faq.reordered';
    case AssistantSuggested = 'assistant.suggested';
    case AiSettingsUpdated = 'ai_settings.updated';
    case TurnstileSettingsUpdated = 'turnstile_settings.updated';
    case PushSettingsUpdated = 'push_settings.updated';
    case SmsSettingsUpdated = 'sms_settings.updated';
    case SearchConsoleUpdated = 'search_console.updated';
    case NewsletterSettingsUpdated = 'newsletter.settings_updated';
    case NewsletterSubscriberDeleted = 'newsletter.subscriber_deleted';
    case NewsletterSent = 'newsletter.sent';
    case ContentBlockCreated = 'content_block.created';
    case ContentBlockUpdated = 'content_block.updated';
    case ContentBlockDeleted = 'content_block.deleted';
    case RecordRevisionRestored = 'content.revision_restored';
    case ChangeSetUndone = 'change_set.undone';
    case ChangeSetPublished = 'change_set.published';
    case ChangeSetDiscarded = 'change_set.discarded';

    case CommentApproved = 'comment.approved';
    case CommentHidden = 'comment.hidden';
    case CommentDeleted = 'comment.deleted';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
