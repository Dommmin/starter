<?php

namespace App\Support\AdminMenu;

/**
 * The only place to edit the panel menu. Order here is the order on screen;
 * at most three levels: group, entry, sub-entry. A new entry needs a node
 * here and a route with `->can()`.
 */
final class AdminMenu
{
    /**
     * @return list<array{id: string, label: string|null, defaultOpen: bool, nodes: list<MenuNode>}>
     */
    public static function groups(): array
    {
        return [
            [
                'id' => 'dashboard',
                'label' => null,
                'defaultOpen' => false,
                'nodes' => [
                    MenuNode::make('dashboard', 'admin.dashboard', 'admin.index', 'layout-grid'),
                ],
            ],
            [
                'id' => 'assistant',
                'label' => 'admin.nav.ai',
                'defaultOpen' => true,
                'nodes' => [
                    MenuNode::make('assistant', 'admin.assistant.chat.navLabel', 'admin.assistant.chat', 'sparkles'),
                    MenuNode::make('assistant-settings', 'admin.ai.navLabel', 'admin.assistant.settings', 'key-round'),
                ],
            ],
            [
                'id' => 'blog',
                'label' => 'admin.nav.blog',
                'defaultOpen' => true,
                'nodes' => [
                    MenuNode::make('articles', 'admin.articles.navLabel', 'admin.articles.index', 'newspaper'),
                    MenuNode::make('article-series', 'admin.articleSeries.navLabel', 'admin.article-series.index', 'list-ordered'),
                    MenuNode::make('tags', 'admin.tags.navLabel', 'admin.tags.index', 'tags'),
                    MenuNode::make('article-ctas', 'admin.articleCtas.navLabel', 'admin.article-ctas.index', 'megaphone'),
                    MenuNode::make('comments', 'admin.comments.navLabel', 'admin.comments.index', 'message-square'),
                ],
            ],
            [
                'id' => 'website',
                'label' => 'admin.nav.website',
                'defaultOpen' => true,
                'nodes' => [
                    MenuNode::make('pages', 'admin.pages.navLabel', 'admin.pages.index', 'file-text'),
                    MenuNode::make('home-sections', 'admin.homeSections.navLabel', 'admin.home-sections.index', 'layout-template'),
                    MenuNode::make('navigation', 'admin.navigation.navLabel', 'admin.navigation.index', 'list-tree'),
                    MenuNode::make('themes', 'admin.themes.navLabel', 'admin.themes.index', 'palette'),
                    MenuNode::make('media', 'admin.media.navLabel', 'admin.media.index', 'images')->keywords('admin.media.keywords'),
                    MenuNode::make('services', 'admin.services.navLabel', 'admin.services.index', 'boxes'),
                    MenuNode::make('projects', 'admin.projects.navLabel', 'admin.projects.index', 'briefcase'),
                    MenuNode::make('faqs', 'admin.faqs.navLabel', 'admin.faqs.index', 'circle-help'),
                    // app:make-resource: new navigation items
                ],
            ],
            [
                'id' => 'communication',
                'label' => 'admin.nav.communication',
                'defaultOpen' => true,
                'nodes' => [
                    MenuNode::make('contact', 'admin.contact.navLabel', 'admin.contact.index', 'inbox'),
                    MenuNode::make('contact-forms', 'admin.contactForms.navLabel', 'admin.contact-forms.index', 'clipboard-list'),
                    MenuNode::make('newsletter', 'admin.newsletter.navLabel', 'admin.newsletter.index', 'mail')
                        ->children(
                            MenuNode::make('newsletter-settings', 'admin.newsletter.settingsTitle', 'admin.newsletter.settings.edit', 'sliders-horizontal'),
                        ),
                    MenuNode::make('lead-magnets', 'admin.leadMagnets.navLabel', 'admin.lead-magnets.index', 'file-down'),
                ],
            ],
            [
                'id' => 'seo',
                'label' => 'admin.nav.seo',
                'defaultOpen' => false,
                'nodes' => [
                    MenuNode::make('search-stats', 'admin.searchStats.navLabel', 'admin.search-stats.index', 'chart-no-axes-column'),
                    MenuNode::make('quality', 'admin.quality.navLabel', 'admin.quality.index', 'list-checks'),
                    MenuNode::make('redirects', 'admin.redirects.navLabel', 'admin.redirects.index', 'waypoints')->keywords('admin.redirects.keywords')
                        ->children(
                            MenuNode::make('not-found', 'admin.redirects.notFound.open', 'admin.redirects.not-found.index', 'file-question'),
                        ),
                ],
            ],
            [
                'id' => 'system',
                'label' => 'admin.nav.system',
                'defaultOpen' => false,
                'nodes' => [
                    MenuNode::make('site-settings', 'admin.nav.siteSettings', 'admin.site-settings.edit', 'sliders-horizontal')
                        ->sections([
                            'theme' => 'admin.themes.title',
                            'general' => 'admin.siteSettings.sections.general.title',
                            'appearance' => 'admin.siteSettings.sections.appearance.title',
                            'contact' => 'admin.siteSettings.sections.contact.title',
                            'hours' => 'admin.siteSettings.sections.hours.title',
                            'social' => 'admin.siteSettings.sections.social.title',
                            'seo' => 'admin.siteSettings.sections.seo.title',
                            'notifications' => 'admin.siteSettings.sections.notifications.title',
                            'article' => 'admin.siteSettings.sections.article.title',
                            'announcement' => 'admin.siteSettings.sections.announcement.title',
                        ]),
                    MenuNode::make('users', 'admin.users.title', 'admin.users.index', 'users')->keywords('admin.users.keywords')
                        ->children(
                            MenuNode::make('roles', 'admin.roles.navLabel', 'admin.roles.index', 'shield-check'),
                        ),
                    MenuNode::make('audit', 'admin.audit.navLabel', 'admin.audit.index', 'history'),
                    MenuNode::make('system', 'admin.platformBadge', 'admin.system.index', 'server-cog'),
                    MenuNode::make('design-system', 'admin.designSystem.navLabel', 'admin.design-system', 'palette'),
                ],
            ],
        ];
    }

    /**
     * @return list<MenuNode>
     */
    public static function footer(): array
    {
        return [
            MenuNode::make('trash', 'admin.trash.navLabel', 'admin.trash.index', 'trash-2')->keywords('admin.trash.keywords'),
        ];
    }
}
