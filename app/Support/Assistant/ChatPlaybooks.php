<?php

namespace App\Support\Assistant;

/**
 * Short step-by-step checklists the chat agent can load for large tasks.
 * Static text only: nothing here reads or changes data.
 */
final class ChatPlaybooks
{
    /**
     * @var list<string>
     */
    public const array NAMES = ['new_site', 'blog_posts', 'tone_change'];

    /**
     * The checklist of a playbook, or null for an unknown name.
     */
    public static function text(string $name): ?string
    {
        return match ($name) {
            'new_site' => self::newSite(),
            'blog_posts' => self::blogPosts(),
            'tone_change' => self::toneChange(),
            default => null,
        };
    }

    private static function newSite(): string
    {
        return implode("\n", [
            'Playbook new_site: build a complete small business website as drafts.',
            '1. Call show_site to see the site name, languages, menus, content counts and home page sections.',
            '2. Fill every home page section with save_home_section_draft; do not leave a section empty.',
            '3. Propose the site settings with save_site_settings first: site name, tagline, contact details given by the person and footer text.',
            '   Address, phone, e-mail and social links in the settings come from the starter, not from the client: only address, postal code, city and social links can be cleared with an empty value; for phone and e-mail enter the value from the request, and if it gives none say so in the summary; never invent contact details (address, postal code, hours, names).',
            '4. Write the pages (contact details only as in the settings): about us, services overview and contact, each as a page draft (the contact page with contact_form true).',
            '5. Save every service as its own service record.',
            '6. Save the frequently asked questions as FAQ records, then fill the FAQ home page section.',
            '7. Add the header and footer menu items so every new page is reachable from the menu; then check `unlinkedPages` in show_site and fill the gaps.',
            '8. Put [DO UZUPEŁNIENIA] wherever a fact is missing (prices, address, phone, legal texts) and list those items for the person.',
            '9. Finish with a summary of what you saved and what the person must do.',
            'What you will not do: publish anything, enable a home page section, or add images and other media. Say so in the summary.',
        ]);
    }

    private static function blogPosts(): string
    {
        return implode("\n", [
            'Playbook blog_posts: write several articles as drafts.',
            '1. Call list_content for articles and menu to see what already exists and avoid duplicates.',
            '2. Write each article as a draft with save_article_draft; a published article changes only through its working copy.',
            '3. Make sure the header or footer menu has a link to the blog; add it if missing. The menu item points to the article list (list=articles); do not create a placeholder page for it.',
            '4. Link inside article text only to pages and articles that exist (check with list_content).',
            '5. Put [DO UZUPEŁNIENIA] where a fact is missing and list those items in your summary.',
        ]);
    }

    private static function toneChange(): string
    {
        return implode("\n", [
            'Playbook tone_change: rewrite many pages in a different tone.',
            '1. Call list_content for pages and note which are published.',
            '2. For every published page, save a working copy with save_page_draft; never touch the live text.',
            '3. Keep all facts, names, numbers and link addresses unchanged; change only wording.',
            '4. If the person asked to shorten the text, report how many characters each page lost.',
            '5. Finish with the list of changed pages; the person publishes the set.',
        ]);
    }
}
