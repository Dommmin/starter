type ContentFormat = App.Enums.ContentFormat;

type SavedTranslation =
    | { body: unknown; bodyMarkdown: string | null }
    | undefined;

/**
 * Format of the saved body of a translation, or `null` while nothing has been
 * written. A saved format is fixed: converting between rich text and markdown
 * would drop what the other one cannot hold.
 */
export function savedContentFormat(
    translation: SavedTranslation,
): ContentFormat | null {
    if (translation?.body !== null && translation?.body !== undefined) {
        return 'tiptap';
    }

    return translation?.bodyMarkdown ? 'markdown' : null;
}

type ContentFormatLabelKey =
    | 'admin.contentFormat.label'
    | 'admin.contentFormat.hint'
    | 'admin.contentFormat.hintWritten'
    | 'admin.contentFormat.tiptap'
    | 'admin.contentFormat.markdown';

/**
 * Editor choice shown above a body that has not been saved yet. Once the
 * author has typed something, the other editor is unavailable until the
 * content is cleared.
 */
export function contentFormatField(
    t: (key: ContentFormatLabelKey) => string,
    current: ContentFormat,
    hasContent: boolean,
) {
    return {
        type: 'select' as const,
        name: 'content_format' as const,
        label: t('admin.contentFormat.label'),
        hint: t(
            hasContent
                ? 'admin.contentFormat.hintWritten'
                : 'admin.contentFormat.hint',
        ),
        options: (['tiptap', 'markdown'] as const).map((format) => ({
            value: format,
            label: t(`admin.contentFormat.${format}`),
            disabled: hasContent && format !== current,
        })),
    };
}
