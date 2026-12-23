<?php

use App\Http\Controllers\Admin\ArticleCtas\ArticleCtaController;
use App\Http\Controllers\Admin\Articles\ArticleController;
use App\Http\Controllers\Admin\ArticleSeries\ArticleSeriesController;
use App\Http\Controllers\Admin\Assistant\ChatController;
use App\Http\Controllers\Admin\Assistant\ContactReplySuggestionController;
use App\Http\Controllers\Admin\Assistant\FaqSuggestionController;
use App\Http\Controllers\Admin\Assistant\MediaAltTextSuggestionController;
use App\Http\Controllers\Admin\Assistant\SeoMetaSuggestionController;
use App\Http\Controllers\Admin\Assistant\TextRewriteController;
use App\Http\Controllers\Admin\Assistant\ThemeProposalController;
use App\Http\Controllers\Admin\Assistant\TranslationSuggestionController;
use App\Http\Controllers\Admin\Audit\AuditLogController;
use App\Http\Controllers\Admin\ChangeLog\ChangeSetController;
use App\Http\Controllers\Admin\Comments\CommentModerationController;
use App\Http\Controllers\Admin\Contact\ContactMessageController;
use App\Http\Controllers\Admin\ContactForms\ContactFormController;
use App\Http\Controllers\Admin\Content\ContentPreviewController;
use App\Http\Controllers\Admin\Content\ContentPreviewLinkController;
use App\Http\Controllers\Admin\Content\ContentRevisionController;
use App\Http\Controllers\Admin\Content\RecordRevisionController;
use App\Http\Controllers\Admin\ContentExportController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DashboardLayoutController;
use App\Http\Controllers\Admin\Faqs\FaqController;
use App\Http\Controllers\Admin\HomeSections\HomeSectionController;
use App\Http\Controllers\Admin\Import\ImportController;
use App\Http\Controllers\Admin\LeadMagnets\LeadMagnetController;
use App\Http\Controllers\Admin\Media\MediaAssetController;
use App\Http\Controllers\Admin\Navigation\MenuItemController;
use App\Http\Controllers\Admin\Newsletter\ArticleNewsletterController;
use App\Http\Controllers\Admin\Newsletter\NewsletterSettingsController;
use App\Http\Controllers\Admin\Newsletter\SubscriberController;
use App\Http\Controllers\Admin\Notifications\NotificationController;
use App\Http\Controllers\Admin\Pages\ContentBlockController;
use App\Http\Controllers\Admin\Pages\PageController;
use App\Http\Controllers\Admin\Pages\PageSectionController;
use App\Http\Controllers\Admin\Projects\ProjectController;
use App\Http\Controllers\Admin\Quality\ContentQualityController;
use App\Http\Controllers\Admin\Quality\SeoAuditController;
use App\Http\Controllers\Admin\Redirects\NotFoundLogController;
use App\Http\Controllers\Admin\Redirects\RedirectController;
use App\Http\Controllers\Admin\Roles\RoleController;
use App\Http\Controllers\Admin\SavedViews\SavedListViewController;
use App\Http\Controllers\Admin\Search\AdminSearchController;
use App\Http\Controllers\Admin\Search\ContentLinkSearchController;
use App\Http\Controllers\Admin\Search\SearchStatsController;
use App\Http\Controllers\Admin\Services\ServiceController;
use App\Http\Controllers\Admin\Settings\AiSettingsController;
use App\Http\Controllers\Admin\Settings\PushSettingsController;
use App\Http\Controllers\Admin\Settings\SearchConsoleSettingsController;
use App\Http\Controllers\Admin\Settings\SitePublicationController;
use App\Http\Controllers\Admin\Settings\SiteSettingsController;
use App\Http\Controllers\Admin\Settings\SmsSettingsController;
use App\Http\Controllers\Admin\Settings\ThemePreviewController;
use App\Http\Controllers\Admin\Settings\TurnstileSettingsController;
use App\Http\Controllers\Admin\SystemStatusController;
use App\Http\Controllers\Admin\Tags\TagController;
use App\Http\Controllers\Admin\Themes\CustomThemeController;
use App\Http\Controllers\Admin\Themes\ThemeDraftController;
use App\Http\Controllers\Admin\Trash\TrashController;
use App\Http\Controllers\Admin\UserIndexController;
use App\Http\Controllers\Admin\Users\UserController;
use App\Http\Middleware\EnsureCanAccessAdminPanel;
use App\Http\Middleware\FlushPageCacheAfterChanges;
use App\Models\Article;
use App\Models\ArticleCta;
use App\Models\ArticleSeries;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\CustomTheme;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\Role;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureCanAccessAdminPanel::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('index');
        Route::put('/dashboard/layout', [DashboardLayoutController::class, 'update'])
            ->name('dashboard.layout.update');
        Route::delete('/dashboard/layout', [DashboardLayoutController::class, 'destroy'])
            ->name('dashboard.layout.destroy');
        Route::middleware('throttle:60,1,notifications')
            ->prefix('notifications')
            ->name('notifications.')
            ->group(function () {
                Route::get('/', [NotificationController::class, 'index'])->name('index');
                Route::post('/read', [NotificationController::class, 'readAll'])->name('read-all');
                Route::post('/{notification}/read', [NotificationController::class, 'read'])
                    ->whereUuid('notification')
                    ->name('read');
                Route::delete('/read', [NotificationController::class, 'destroyRead'])->name('destroy-read');
            });
        Route::get('/search', AdminSearchController::class)
            ->name('search')
            ->middleware('throttle:60,1');
        Route::get('/content-links', ContentLinkSearchController::class)
            ->name('content-links')
            ->middleware('throttle:60,1,content-links');
        Route::post('/assistant/seo-meta', SeoMetaSuggestionController::class)
            ->name('assistant.seo-meta')
            ->middleware('throttle:assistant');
        Route::post('/assistant/media/{mediaAsset}/alt-text', MediaAltTextSuggestionController::class)
            ->name('assistant.media-alt-text')
            ->middleware('throttle:assistant');
        Route::post('/assistant/text-rewrite', TextRewriteController::class)
            ->name('assistant.text-rewrite')
            ->middleware('throttle:assistant');
        Route::post('/assistant/translation', TranslationSuggestionController::class)
            ->name('assistant.translation')
            ->middleware('throttle:assistant');
        Route::post('/assistant/faqs', FaqSuggestionController::class)
            ->name('assistant.faqs')
            ->middleware(['module:faq', 'throttle:assistant']);
        Route::post('/assistant/contact-reply', ContactReplySuggestionController::class)
            ->name('assistant.contact-reply')
            ->middleware('throttle:assistant');
        // A proposal is only a draft of this session, so the page cache stays.
        Route::post('/assistant/theme', ThemeProposalController::class)
            ->name('assistant.theme')
            ->middleware('throttle:assistant')
            ->withoutMiddleware(FlushPageCacheAfterChanges::class);
        // The chat screen stays reachable while the feature is unavailable:
        // it explains why. The page itself checks the feature.
        Route::get('/assistant/chat/{conversation?}', [ChatController::class, 'index'])
            ->whereUuid('conversation')
            ->name('assistant.chat')
            ->can('use-assistant-chat');
        Route::post('/assistant/chat', [ChatController::class, 'store'])
            ->name('assistant.chat.send')
            ->can('use-assistant-chat')
            ->middleware('throttle:assistant');
        Route::get('/assistant/settings', [AiSettingsController::class, 'index'])
            ->name('assistant.settings')
            ->can('view', SiteSetting::class);
        Route::get('/system', [SystemStatusController::class, 'index'])
            ->name('system.index')
            ->can('view', SiteSetting::class);
        Route::get('/system/export', ContentExportController::class)
            ->name('system.export')
            ->can('exportContent', SiteSetting::class)
            ->middleware(['password.confirm', 'throttle:5,1']);
        Route::put('/system/publication', [SitePublicationController::class, 'update'])
            ->name('system.publication.update')
            ->can('update', SiteSetting::class);
        Route::put('/system/maintenance', [SitePublicationController::class, 'updateMaintenance'])
            ->name('system.maintenance.update')
            ->can('update', SiteSetting::class);
        Route::put('/system/ai', [AiSettingsController::class, 'update'])
            ->name('system.ai.update')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::delete('/system/ai/{provider}', [AiSettingsController::class, 'destroy'])
            ->name('system.ai.destroy')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::put('/system/push', [PushSettingsController::class, 'update'])
            ->name('system.push.update')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::delete('/system/push', [PushSettingsController::class, 'destroy'])
            ->name('system.push.destroy')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::put('/system/turnstile', [TurnstileSettingsController::class, 'update'])
            ->name('system.turnstile.update')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::delete('/system/turnstile', [TurnstileSettingsController::class, 'destroy'])
            ->name('system.turnstile.destroy')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::put('/system/sms', [SmsSettingsController::class, 'update'])
            ->name('system.sms.update')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::delete('/system/sms', [SmsSettingsController::class, 'destroy'])
            ->name('system.sms.destroy')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::post('/system/sms/test', [SmsSettingsController::class, 'test'])
            ->name('system.sms.test')
            ->can('update', SiteSetting::class)
            ->middleware(['password.confirm', 'throttle:5,1']);
        Route::get('/search-stats', SearchStatsController::class)
            ->name('search-stats.index')
            ->can('viewAny', Page::class);
        Route::put('/search-stats/connection', [SearchConsoleSettingsController::class, 'update'])
            ->name('search-stats.connection.update')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::delete('/search-stats/connection', [SearchConsoleSettingsController::class, 'destroy'])
            ->name('search-stats.connection.destroy')
            ->can('update', SiteSetting::class)
            ->middleware('password.confirm');
        Route::post('/system/test-mail', [SitePublicationController::class, 'sendTestMail'])
            ->name('system.test-mail.store')
            ->can('update', SiteSetting::class)
            ->middleware('throttle:3,1');
        Route::get('/users', [UserIndexController::class, 'index'])
            ->name('users.index')
            ->can('viewAny', User::class);
        Route::get('/users/create', [UserController::class, 'create'])
            ->name('users.create')
            ->can('create', User::class);
        Route::post('/users', [UserController::class, 'store'])
            ->name('users.store')
            ->can('create', User::class)
            ->middleware('password.confirm');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])
            ->name('users.edit')
            ->can('update', 'user');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->name('users.update')
            ->can('update', 'user')
            ->middleware('password.confirm');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->name('users.destroy')
            ->can('delete', 'user')
            ->middleware('password.confirm');
        Route::get('/roles', [RoleController::class, 'index'])
            ->name('roles.index')
            ->can('viewAny', Role::class);
        Route::get('/roles/create', [RoleController::class, 'create'])
            ->name('roles.create')
            ->can('create', Role::class);
        Route::post('/roles', [RoleController::class, 'store'])
            ->name('roles.store')
            ->can('create', Role::class)
            ->middleware('password.confirm');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])
            ->name('roles.edit')
            ->whereNumber('role')
            ->can('view', 'role');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->name('roles.update')
            ->whereNumber('role')
            ->can('update', 'role')
            ->middleware('password.confirm');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
            ->name('roles.destroy')
            ->whereNumber('role')
            ->can('delete', 'role')
            ->middleware('password.confirm');
        Route::get('/audit', [AuditLogController::class, 'index'])
            ->name('audit.index')
            ->can('viewAny', AuditLog::class);

        Route::get('/change-sets/{changeSet}', [ChangeSetController::class, 'show'])
            ->name('change-sets.show');
        Route::post('/change-sets/{changeSet}/undo', [ChangeSetController::class, 'undo'])
            ->name('change-sets.undo');
        Route::post('/change-sets/{changeSet}/publish', [ChangeSetController::class, 'publish'])
            ->name('change-sets.publish');
        Route::post('/change-sets/{changeSet}/discard', [ChangeSetController::class, 'discard'])
            ->name('change-sets.discard');
        Route::post('/change-entries/{changeEntry}/undo', [ChangeSetController::class, 'undoEntry'])
            ->name('change-entries.undo');

        Route::get('/quality', ContentQualityController::class)
            ->name('quality.index')
            ->can('viewAny', Page::class)
            ->middleware('throttle:30,1');

        Route::post('/quality/audit', SeoAuditController::class)
            ->name('quality.audit')
            ->can('create', Page::class)
            ->middleware('throttle:6,1');

        Route::get('/pages', [PageController::class, 'index'])
            ->name('pages.index')
            ->can('viewAny', Page::class);
        Route::get('/pages/create', [PageController::class, 'create'])
            ->name('pages.create')
            ->can('create', Page::class);
        Route::post('/pages', [PageController::class, 'store'])
            ->name('pages.store')
            ->can('create', Page::class);
        Route::get('/pages/{page}/edit', [PageController::class, 'edit'])
            ->name('pages.edit')
            ->can('view', 'page');
        Route::get('/pages/{page}/preview/{contentLocale}', [ContentPreviewController::class, 'page'])
            ->name('pages.preview')
            ->middleware('signed')
            ->can('preview', 'page');
        Route::put('/pages/{page}', [PageController::class, 'update'])
            ->name('pages.update')
            ->can('update', 'page');
        Route::delete('/pages/{page}', [PageController::class, 'destroy'])
            ->name('pages.destroy')
            ->can('delete', 'page');

        Route::get('/pages/{page}/sections', [PageSectionController::class, 'index'])
            ->name('pages.sections.index')
            ->can('view', 'page');
        Route::post('/pages/{page}/sections', [PageSectionController::class, 'store'])
            ->name('pages.sections.store')
            ->can('update', 'page');
        Route::put('/pages/{page}/sections/order', [PageSectionController::class, 'reorder'])
            ->name('pages.sections.reorder')
            ->can('update', 'page');
        Route::get('/pages/{page}/sections/{pageSection}/edit', [PageSectionController::class, 'edit'])
            ->whereNumber('pageSection')
            ->name('pages.sections.edit')
            ->can('view', 'page');
        Route::put('/pages/{page}/sections/{pageSection}', [PageSectionController::class, 'update'])
            ->whereNumber('pageSection')
            ->name('pages.sections.update')
            ->can('update', 'page')
            ->can('update', ['pageSection', 'page']);
        Route::patch('/pages/{page}/sections/{pageSection}/visibility', [PageSectionController::class, 'visibility'])
            ->whereNumber('pageSection')
            ->name('pages.sections.visibility')
            ->can('update', 'page')
            ->can('arrange', ['pageSection', 'page']);
        Route::delete('/pages/{page}/sections/{pageSection}', [PageSectionController::class, 'destroy'])
            ->whereNumber('pageSection')
            ->name('pages.sections.destroy')
            ->can('update', 'page')
            ->can('arrange', ['pageSection', 'page']);
        Route::get('/pages/{page}/revisions/{revision}', [ContentRevisionController::class, 'pageChanges'])
            ->whereNumber('revision')
            ->name('pages.revisions.show')
            ->can('update', 'page');
        Route::post('/pages/{page}/revisions/{revision}/restore', [ContentRevisionController::class, 'page'])
            ->whereNumber('revision')
            ->name('pages.revisions.restore')
            ->can('updateContent', 'page');
        Route::post('/pages/{page}/preview-links', [ContentPreviewLinkController::class, 'storeForPage'])
            ->name('pages.preview-links.store')
            ->can('update', 'page')
            ->middleware('throttle:20,1');
        Route::delete('/pages/{page}/preview-links/{previewLink}', [ContentPreviewLinkController::class, 'destroyForPage'])
            ->whereNumber('previewLink')
            ->name('pages.preview-links.destroy')
            ->can('update', 'page');
        Route::post('/pages/{page}/sections/{pageSection}/share', [ContentBlockController::class, 'share'])
            ->whereNumber('pageSection')
            ->name('pages.sections.share')
            ->can('update', 'page')
            ->can('arrange', ['pageSection', 'page']);
        Route::post('/pages/{page}/sections/{pageSection}/detach', [ContentBlockController::class, 'detach'])
            ->whereNumber('pageSection')
            ->name('pages.sections.detach')
            ->can('update', 'page')
            ->can('arrange', ['pageSection', 'page']);
        Route::post('/pages/{page}/blocks', [ContentBlockController::class, 'insert'])
            ->name('pages.blocks.insert')
            ->can('update', 'page');
        Route::delete('/pages/{page}/blocks/{contentBlock}', [ContentBlockController::class, 'destroy'])
            ->whereNumber('contentBlock')
            ->name('pages.blocks.destroy')
            ->can('update', 'page')
            ->can('delete', 'contentBlock');
        Route::post('/pages/{page}/duplicate', [PageController::class, 'duplicate'])
            ->name('pages.duplicate')
            ->can('duplicate', 'page');

        Route::get('/articles', [ArticleController::class, 'index'])
            ->name('articles.index')
            ->can('viewAny', Article::class);
        Route::get('/articles/create', [ArticleController::class, 'create'])
            ->name('articles.create')
            ->can('create', Article::class);
        Route::post('/articles', [ArticleController::class, 'store'])
            ->name('articles.store')
            ->can('create', Article::class);
        Route::get('/articles/{article}/edit', [ArticleController::class, 'edit'])
            ->name('articles.edit')
            ->can('view', 'article');
        Route::get('/articles/{article}/preview/{contentLocale}', [ContentPreviewController::class, 'article'])
            ->name('articles.preview')
            ->middleware('signed')
            ->can('preview', 'article');
        Route::put('/articles/{article}', [ArticleController::class, 'update'])
            ->name('articles.update')
            ->can('update', 'article');
        Route::delete('/articles/{article}', [ArticleController::class, 'destroy'])
            ->name('articles.destroy')
            ->can('delete', 'article');
        Route::get('/articles/{article}/revisions/{revision}', [ContentRevisionController::class, 'articleChanges'])
            ->whereNumber('revision')
            ->name('articles.revisions.show')
            ->can('update', 'article');
        Route::post('/articles/{article}/revisions/{revision}/restore', [ContentRevisionController::class, 'article'])
            ->whereNumber('revision')
            ->name('articles.revisions.restore')
            ->can('updateContent', 'article');
        Route::post('/articles/{article}/preview-links', [ContentPreviewLinkController::class, 'storeForArticle'])
            ->name('articles.preview-links.store')
            ->can('update', 'article')
            ->middleware('throttle:20,1');
        Route::delete('/articles/{article}/preview-links/{previewLink}', [ContentPreviewLinkController::class, 'destroyForArticle'])
            ->whereNumber('previewLink')
            ->name('articles.preview-links.destroy')
            ->can('update', 'article');
        Route::post('/articles/{article}/duplicate', [ArticleController::class, 'duplicate'])
            ->name('articles.duplicate')
            ->can('duplicate', 'article');

        Route::get('/records/{type}/{id}/revisions/{revision}', [RecordRevisionController::class, 'show'])
            ->whereNumber('id')
            ->whereNumber('revision')
            ->name('records.revisions.show');
        Route::post('/records/{type}/{id}/revisions/{revision}/restore', [RecordRevisionController::class, 'restore'])
            ->whereNumber('id')
            ->whereNumber('revision')
            ->name('records.revisions.restore');

        Route::get('/saved-views', [SavedListViewController::class, 'index'])
            ->name('saved-views.index');
        Route::post('/saved-views', [SavedListViewController::class, 'store'])
            ->name('saved-views.store')
            ->middleware('throttle:30,1');
        Route::delete('/saved-views/{savedListView}', [SavedListViewController::class, 'destroy'])
            ->name('saved-views.destroy');

        Route::get('/import/{module}', [ImportController::class, 'show'])
            ->whereIn('module', ['faqs', 'redirects', 'tags'])
            ->name('import.show');
        Route::post('/import/{module}/preview', [ImportController::class, 'preview'])
            ->whereIn('module', ['faqs', 'redirects', 'tags'])
            ->name('import.preview')
            ->middleware('throttle:20,1');
        Route::post('/import/{module}', [ImportController::class, 'store'])
            ->whereIn('module', ['faqs', 'redirects', 'tags'])
            ->name('import.store');

        Route::get('/trash', [TrashController::class, 'index'])
            ->name('trash.index')
            ->can('view-trash');
        Route::put('/trash/{type}/{id}/restore', [TrashController::class, 'restore'])
            ->whereIn('type', ['pages', 'articles'])
            ->whereNumber('id')
            ->name('trash.restore');
        Route::delete('/trash/{type}/{id}', [TrashController::class, 'destroy'])
            ->whereIn('type', ['pages', 'articles'])
            ->whereNumber('id')
            ->name('trash.destroy');

        Route::get('/article-ctas', [ArticleCtaController::class, 'index'])
            ->name('article-ctas.index')
            ->can('viewAny', ArticleCta::class);
        Route::get('/article-ctas/create', [ArticleCtaController::class, 'create'])
            ->name('article-ctas.create')
            ->can('create', ArticleCta::class);
        Route::post('/article-ctas', [ArticleCtaController::class, 'store'])
            ->name('article-ctas.store')
            ->can('create', ArticleCta::class);
        Route::get('/article-ctas/{cta}/edit', [ArticleCtaController::class, 'edit'])
            ->name('article-ctas.edit')
            ->can('view', 'cta');
        Route::put('/article-ctas/{cta}', [ArticleCtaController::class, 'update'])
            ->name('article-ctas.update')
            ->can('update', 'cta');
        Route::delete('/article-ctas/{cta}', [ArticleCtaController::class, 'destroy'])
            ->name('article-ctas.destroy')
            ->can('delete', 'cta');

        Route::get('/article-series', [ArticleSeriesController::class, 'index'])
            ->name('article-series.index')
            ->can('viewAny', ArticleSeries::class);
        Route::get('/article-series/create', [ArticleSeriesController::class, 'create'])
            ->name('article-series.create')
            ->can('create', ArticleSeries::class);
        Route::post('/article-series', [ArticleSeriesController::class, 'store'])
            ->name('article-series.store')
            ->can('create', ArticleSeries::class);
        Route::get('/article-series/{series}/edit', [ArticleSeriesController::class, 'edit'])
            ->name('article-series.edit')
            ->can('view', 'series');
        Route::put('/article-series/{series}', [ArticleSeriesController::class, 'update'])
            ->name('article-series.update')
            ->can('update', 'series');
        Route::delete('/article-series/{series}', [ArticleSeriesController::class, 'destroy'])
            ->name('article-series.destroy')
            ->can('delete', 'series');

        Route::get('/tags', [TagController::class, 'index'])
            ->name('tags.index')
            ->can('viewAny', Tag::class);
        Route::get('/tags/create', [TagController::class, 'create'])
            ->name('tags.create')
            ->can('create', Tag::class);
        Route::post('/tags', [TagController::class, 'store'])
            ->name('tags.store')
            ->can('create', Tag::class);
        Route::get('/tags/{tag}/edit', [TagController::class, 'edit'])
            ->name('tags.edit')
            ->can('view', 'tag');
        Route::put('/tags/{tag}', [TagController::class, 'update'])
            ->name('tags.update')
            ->can('update', 'tag');
        Route::delete('/tags/{tag}', [TagController::class, 'destroy'])
            ->name('tags.destroy')
            ->can('delete', 'tag');

        Route::middleware('module:newsletter')->group(function () {
            Route::get('/newsletter', [SubscriberController::class, 'index'])
                ->name('newsletter.index')
                ->can('viewAny', NewsletterSubscriber::class);
            Route::get('/newsletter/export', [SubscriberController::class, 'export'])
                ->name('newsletter.export')
                ->can('export', NewsletterSubscriber::class)
                ->middleware(['password.confirm', 'throttle:5,1']);
            Route::delete('/newsletter/subscribers/{subscriber}', [SubscriberController::class, 'destroy'])
                ->name('newsletter.destroy')
                ->can('delete', 'subscriber');
            Route::get('/newsletter/settings', [NewsletterSettingsController::class, 'edit'])
                ->name('newsletter.settings.edit')
                ->can('updateSettings', NewsletterSubscriber::class);
            Route::put('/newsletter/settings', [NewsletterSettingsController::class, 'update'])
                ->name('newsletter.settings.update')
                ->can('updateSettings', NewsletterSubscriber::class)
                ->middleware('password.confirm');
            Route::post('/newsletter/settings/test', [NewsletterSettingsController::class, 'test'])
                ->name('newsletter.settings.test')
                ->can('updateSettings', NewsletterSubscriber::class)
                ->middleware(['password.confirm', 'throttle:5,1']);
            Route::post('/articles/{article}/newsletter', [ArticleNewsletterController::class, 'store'])
                ->name('articles.newsletter.store')
                ->can('send', NewsletterSubscriber::class);
        });

        Route::middleware('module:lead_magnets')->group(function () {
            Route::get('/lead-magnets', [LeadMagnetController::class, 'index'])
                ->name('lead-magnets.index')
                ->can('viewAny', LeadMagnet::class);
            Route::get('/lead-magnets/create', [LeadMagnetController::class, 'create'])
                ->name('lead-magnets.create')
                ->can('create', LeadMagnet::class);
            Route::post('/lead-magnets', [LeadMagnetController::class, 'store'])
                ->name('lead-magnets.store')
                ->can('create', LeadMagnet::class);
            Route::get('/lead-magnets/{leadMagnet}/edit', [LeadMagnetController::class, 'edit'])
                ->name('lead-magnets.edit')
                ->can('view', 'leadMagnet');
            Route::put('/lead-magnets/{leadMagnet}', [LeadMagnetController::class, 'update'])
                ->name('lead-magnets.update')
                ->can('update', 'leadMagnet');
            Route::delete('/lead-magnets/{leadMagnet}', [LeadMagnetController::class, 'destroy'])
                ->name('lead-magnets.destroy')
                ->can('delete', 'leadMagnet');
        });

        Route::middleware('module:comments')->group(function () {
            Route::get('/comments', [CommentModerationController::class, 'index'])
                ->name('comments.index')
                ->can('viewAny', Comment::class);
            Route::patch('/comments/{comment}/approve', [CommentModerationController::class, 'approve'])
                ->name('comments.approve')
                ->can('moderate', 'comment');
            Route::patch('/comments/{comment}/hide', [CommentModerationController::class, 'hide'])
                ->name('comments.hide')
                ->can('moderate', 'comment');
            Route::delete('/comments/{comment}', [CommentModerationController::class, 'destroy'])
                ->name('comments.destroy')
                ->can('delete', 'comment');
        });

        Route::middleware('module:faq')->group(function () {
            Route::get('/faqs', [FaqController::class, 'index'])
                ->name('faqs.index')
                ->can('viewAny', Faq::class);
            Route::get('/faqs/create', [FaqController::class, 'create'])
                ->name('faqs.create')
                ->can('create', Faq::class);
            Route::post('/faqs', [FaqController::class, 'store'])
                ->name('faqs.store')
                ->can('create', Faq::class);
            Route::post('/faqs/many', [FaqController::class, 'storeMany'])
                ->name('faqs.store-many')
                ->can('create', Faq::class);
            Route::get('/faqs/order', [FaqController::class, 'order'])
                ->name('faqs.order')
                ->can('viewAny', Faq::class);
            Route::put('/faqs/order', [FaqController::class, 'reorder'])
                ->name('faqs.reorder')
                ->can('reorder', Faq::class);
            Route::get('/faqs/{faq}/edit', [FaqController::class, 'edit'])
                ->name('faqs.edit')
                ->can('view', 'faq');
            Route::put('/faqs/{faq}', [FaqController::class, 'update'])
                ->name('faqs.update')
                ->can('update', 'faq');
            Route::delete('/faqs/{faq}', [FaqController::class, 'destroy'])
                ->name('faqs.destroy')
                ->can('delete', 'faq');
            Route::post('/faqs/{faq}/duplicate', [FaqController::class, 'duplicate'])
                ->name('faqs.duplicate')
                ->can('duplicate', 'faq');
        });

        Route::get('/media', [MediaAssetController::class, 'index'])
            ->name('media.index')
            ->can('viewAny', MediaAsset::class);
        Route::get('/media/picker', [MediaAssetController::class, 'picker'])
            ->name('media.picker')
            ->can('viewAny', MediaAsset::class);
        Route::post('/media', [MediaAssetController::class, 'store'])
            ->name('media.store')
            ->can('create', MediaAsset::class);
        Route::get('/media/{mediaAsset}/edit', [MediaAssetController::class, 'edit'])
            ->name('media.edit')
            ->can('view', 'mediaAsset');
        Route::get('/media/{mediaAsset}/download', [MediaAssetController::class, 'download'])
            ->name('media.download')
            ->can('view', 'mediaAsset');
        Route::get('/media/{mediaAsset}/preview', [MediaAssetController::class, 'preview'])
            ->name('media.preview')
            ->can('view', 'mediaAsset');
        Route::put('/media/{mediaAsset}', [MediaAssetController::class, 'update'])
            ->name('media.update')
            ->can('update', 'mediaAsset');
        Route::delete('/media/{mediaAsset}', [MediaAssetController::class, 'destroy'])
            ->name('media.destroy')
            ->can('delete', 'mediaAsset');

        Route::get('/contact', [ContactMessageController::class, 'index'])
            ->name('contact.index')
            ->can('viewAny', ContactMessage::class);
        Route::get('/contact-forms', [ContactFormController::class, 'index'])
            ->name('contact-forms.index')
            ->can('viewAny', ContactForm::class);
        Route::get('/contact-forms/create', [ContactFormController::class, 'create'])
            ->name('contact-forms.create')
            ->can('create', ContactForm::class);
        Route::post('/contact-forms', [ContactFormController::class, 'store'])
            ->name('contact-forms.store')
            ->can('create', ContactForm::class);
        Route::get('/contact-forms/{contactForm}/edit', [ContactFormController::class, 'edit'])
            ->name('contact-forms.edit')
            ->can('update', 'contactForm');
        Route::put('/contact-forms/{contactForm}', [ContactFormController::class, 'update'])
            ->name('contact-forms.update')
            ->can('update', 'contactForm');
        Route::delete('/contact-forms/{contactForm}', [ContactFormController::class, 'destroy'])
            ->name('contact-forms.destroy')
            ->can('delete', 'contactForm');
        Route::get('/contact/export', [ContactMessageController::class, 'export'])
            ->name('contact.export')
            ->can('export', ContactMessage::class)
            ->middleware('throttle:10,1');
        Route::delete('/contact', [ContactMessageController::class, 'destroyMany'])
            ->name('contact.destroy-many')
            ->can('viewAny', ContactMessage::class);
        Route::get('/contact/{contactMessage}', [ContactMessageController::class, 'show'])
            ->name('contact.show')
            ->can('view', 'contactMessage');
        Route::patch('/contact/{contactMessage}', [ContactMessageController::class, 'update'])
            ->name('contact.update')
            ->can('update', 'contactMessage');
        Route::post('/contact/{contactMessage}/retry', [ContactMessageController::class, 'retry'])
            ->name('contact.retry')
            ->can('retry', 'contactMessage');
        Route::delete('/contact/{contactMessage}', [ContactMessageController::class, 'destroy'])
            ->name('contact.destroy')
            ->can('delete', 'contactMessage');

        Route::get('/site-settings', [SiteSettingsController::class, 'edit'])
            ->name('site-settings.edit')
            ->can('view', SiteSetting::class);
        Route::put('/site-settings', [SiteSettingsController::class, 'update'])
            ->name('site-settings.update')
            ->can('update', SiteSetting::class);
        Route::get('/themes/preview.css', [ThemePreviewController::class, 'styles'])
            ->name('themes.styles')
            ->can('view', SiteSetting::class);
        Route::post('/themes/preview', [ThemePreviewController::class, 'store'])
            ->name('themes.preview.store')
            ->can('update', SiteSetting::class);
        Route::delete('/themes/preview', [ThemePreviewController::class, 'destroy'])
            ->name('themes.preview.destroy')
            ->can('update', SiteSetting::class);
        // A draft changes nothing visitors see, so the page cache stays.
        Route::post('/themes/draft/preview', [ThemeDraftController::class, 'preview'])
            ->name('themes.draft.preview')
            ->can('create', CustomTheme::class)
            ->middleware('throttle:120,1,theme-draft')
            ->withoutMiddleware(FlushPageCacheAfterChanges::class);
        Route::post('/themes/draft', [ThemeDraftController::class, 'store'])
            ->name('themes.draft.store')
            ->can('create', CustomTheme::class)
            ->withoutMiddleware(FlushPageCacheAfterChanges::class);
        Route::get('/themes', [CustomThemeController::class, 'index'])
            ->name('themes.index')
            ->can('viewAny', CustomTheme::class);
        Route::get('/themes/create', [CustomThemeController::class, 'create'])
            ->name('themes.create')
            ->can('create', CustomTheme::class);
        Route::post('/themes', [CustomThemeController::class, 'store'])
            ->name('themes.store')
            ->can('create', CustomTheme::class);
        Route::get('/themes/{customTheme}/edit', [CustomThemeController::class, 'edit'])
            ->whereNumber('customTheme')
            ->name('themes.edit')
            ->can('view', 'customTheme');
        Route::put('/themes/{customTheme}', [CustomThemeController::class, 'update'])
            ->whereNumber('customTheme')
            ->name('themes.update')
            ->can('update', 'customTheme');
        Route::delete('/themes/{customTheme}', [CustomThemeController::class, 'destroy'])
            ->whereNumber('customTheme')
            ->name('themes.destroy')
            ->can('delete', 'customTheme');
        Route::get('/navigation', [MenuItemController::class, 'index'])
            ->name('navigation.index')
            ->can('viewAny', MenuItem::class);
        Route::get('/navigation/create', [MenuItemController::class, 'create'])
            ->name('navigation.create')
            ->can('create', MenuItem::class);
        Route::post('/navigation', [MenuItemController::class, 'store'])
            ->name('navigation.store')
            ->can('create', MenuItem::class);
        Route::put('/navigation/order', [MenuItemController::class, 'reorder'])
            ->name('navigation.reorder')
            ->can('reorder', MenuItem::class);
        Route::get('/navigation/{menuItem}/edit', [MenuItemController::class, 'edit'])
            ->name('navigation.edit')
            ->can('view', 'menuItem');
        Route::put('/navigation/{menuItem}', [MenuItemController::class, 'update'])
            ->name('navigation.update')
            ->can('update', 'menuItem');
        Route::patch('/navigation/{menuItem}/show', [MenuItemController::class, 'showItem'])
            ->name('navigation.items.show-item')
            ->can('update', 'menuItem');
        Route::delete('/navigation/{menuItem}', [MenuItemController::class, 'destroy'])
            ->name('navigation.destroy')
            ->can('delete', 'menuItem');
        Route::get('/home-sections', [HomeSectionController::class, 'index'])
            ->name('home-sections.index')
            ->can('viewAny', HomeSection::class);
        Route::put('/home-sections/order', [HomeSectionController::class, 'reorder'])
            ->name('home-sections.reorder')
            ->can('reorder', HomeSection::class);
        Route::get('/home-sections/{homeSection}/edit', [HomeSectionController::class, 'edit'])
            ->whereNumber('homeSection')
            ->name('home-sections.edit')
            ->can('view', 'homeSection');
        Route::put('/home-sections/{homeSection}', [HomeSectionController::class, 'update'])
            ->whereNumber('homeSection')
            ->name('home-sections.update')
            ->can('update', 'homeSection');
        Route::patch('/home-sections/{homeSection}/visibility', [HomeSectionController::class, 'visibility'])
            ->whereNumber('homeSection')
            ->name('home-sections.visibility')
            ->can('update', 'homeSection');

        Route::get('/redirects', [RedirectController::class, 'index'])
            ->name('redirects.index')
            ->can('viewAny', Redirect::class);
        Route::get('/redirects/not-found', [NotFoundLogController::class, 'index'])
            ->name('redirects.not-found.index')
            ->can('viewAny', Redirect::class);
        Route::delete('/redirects/not-found/{notFoundLog}', [NotFoundLogController::class, 'destroy'])
            ->whereNumber('notFoundLog')
            ->name('redirects.not-found.destroy')
            ->can('dismissNotFound', Redirect::class);
        Route::delete('/redirects', [RedirectController::class, 'destroyMany'])
            ->name('redirects.destroy-many')
            ->can('viewAny', Redirect::class);
        Route::get('/redirects/create', [RedirectController::class, 'create'])
            ->name('redirects.create')
            ->can('create', Redirect::class);
        Route::post('/redirects', [RedirectController::class, 'store'])
            ->name('redirects.store')
            ->can('create', Redirect::class);
        Route::get('/redirects/{redirect}/edit', [RedirectController::class, 'edit'])
            ->name('redirects.edit')
            ->can('update', 'redirect');
        Route::put('/redirects/{redirect}', [RedirectController::class, 'update'])
            ->name('redirects.update')
            ->can('update', 'redirect');
        Route::delete('/redirects/{redirect}', [RedirectController::class, 'destroy'])
            ->name('redirects.destroy')
            ->can('delete', 'redirect');

        Route::get('/services', [ServiceController::class, 'index'])
            ->name('services.index')
            ->can('viewAny', Service::class);
        Route::delete('/services', [ServiceController::class, 'destroyMany'])
            ->name('services.destroy-many')
            ->can('viewAny', Service::class);
        Route::get('/services/order', [ServiceController::class, 'order'])
            ->name('services.order')
            ->can('viewAny', Service::class);
        Route::put('/services/order', [ServiceController::class, 'reorder'])
            ->name('services.reorder')
            ->can('reorder', Service::class);
        Route::get('/services/create', [ServiceController::class, 'create'])
            ->name('services.create')
            ->can('create', Service::class);
        Route::post('/services', [ServiceController::class, 'store'])
            ->name('services.store')
            ->can('create', Service::class);
        Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])
            ->name('services.edit')
            ->can('update', 'service');
        Route::put('/services/{service}', [ServiceController::class, 'update'])
            ->name('services.update')
            ->can('update', 'service');
        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])
            ->name('services.destroy')
            ->can('delete', 'service');

        Route::get('/projects', [ProjectController::class, 'index'])
            ->name('projects.index')
            ->can('viewAny', Project::class);
        Route::delete('/projects', [ProjectController::class, 'destroyMany'])
            ->name('projects.destroy-many')
            ->can('viewAny', Project::class);
        Route::get('/projects/order', [ProjectController::class, 'order'])
            ->name('projects.order')
            ->can('viewAny', Project::class);
        Route::put('/projects/order', [ProjectController::class, 'reorder'])
            ->name('projects.reorder')
            ->can('reorder', Project::class);
        Route::get('/projects/create', [ProjectController::class, 'create'])
            ->name('projects.create')
            ->can('create', Project::class);
        Route::post('/projects', [ProjectController::class, 'store'])
            ->name('projects.store')
            ->can('create', Project::class);
        Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])
            ->name('projects.edit')
            ->can('update', 'project');
        Route::put('/projects/{project}', [ProjectController::class, 'update'])
            ->name('projects.update')
            ->can('update', 'project');
        Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])
            ->name('projects.destroy')
            ->can('delete', 'project');
    });
