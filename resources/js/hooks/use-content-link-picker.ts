import { useCallback } from 'react';
import type { RichTextLinkPicker } from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { contentLinks } from '@/routes/admin';

/**
 * Search of published content for links in admin rich text fields
 * (`admin.content-links`, JSON, same-origin session), one picker per content
 * language.
 */
export function useContentLinkPicker(): (locale: string) => RichTextLinkPicker {
    const { t } = useTranslation();

    return useCallback(
        (locale: string): RichTextLinkPicker => ({
            load: async (search, signal) => {
                const response = await fetch(
                    contentLinks.url({ query: { q: search, locale } }),
                    {
                        signal,
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    },
                );

                if (!response.ok) {
                    throw new Error(`Link search failed: ${response.status}`);
                }

                const data =
                    (await response.json()) as App.Data.Admin.Search.ContentLinkSearchData;

                return data.results.map((result) => ({
                    title: result.title,
                    url: result.url,
                    typeLabel: t(`admin.richText.links.types.${result.type}`),
                }));
            },
            labels: {
                search: t('admin.richText.links.search'),
                clear: t('admin.richText.links.clear'),
                results: t('admin.richText.links.results'),
                loading: t('admin.richText.links.loading'),
                empty: t('admin.richText.links.empty'),
                error: t('admin.richText.links.error'),
                urlHint: t('admin.richText.links.urlHint'),
                invalid: t('admin.richText.links.invalid'),
            },
        }),
        [t],
    );
}
