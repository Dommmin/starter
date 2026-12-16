import type { RichTextFieldLabels } from '@/design-system/primitives';
import type { TranslationFunction } from '@/i18n';
import { richTextBlockLabels } from '@/lib/rich-text-block-labels';

/** Translated labels of a rich text field in the catalog forms. */
export function richTextFieldLabels(
    t: TranslationFunction,
): RichTextFieldLabels {
    return {
        blocks: richTextBlockLabels(t),
        toolbar: t('admin.richText.toolbar'),
        heading2: t('admin.richText.heading2'),
        heading3: t('admin.richText.heading3'),
        heading4: t('admin.richText.heading4'),
        bold: t('admin.richText.bold'),
        italic: t('admin.richText.italic'),
        underline: t('admin.richText.underline'),
        strike: t('admin.richText.strike'),
        code: t('admin.richText.code'),
        codeBlock: t('admin.richText.codeBlock'),
        alignLeft: t('admin.richText.alignLeft'),
        alignCenter: t('admin.richText.alignCenter'),
        alignRight: t('admin.richText.alignRight'),
        bulletList: t('admin.richText.bulletList'),
        orderedList: t('admin.richText.orderedList'),
        blockquote: t('admin.richText.blockquote'),
        horizontalRule: t('admin.richText.horizontalRule'),
        table: t('admin.richText.table'),
        tableAddRow: t('admin.richText.tableAddRow'),
        tableAddColumn: t('admin.richText.tableAddColumn'),
        tableDeleteRow: t('admin.richText.tableDeleteRow'),
        tableDeleteColumn: t('admin.richText.tableDeleteColumn'),
        tableToggleHeader: t('admin.richText.tableToggleHeader'),
        tableDelete: t('admin.richText.tableDelete'),
        link: t('admin.richText.link'),
        unlink: t('admin.richText.unlink'),
        linkDialogTitle: t('admin.richText.linkDialogTitle'),
        linkUrlLabel: t('admin.richText.linkUrlLabel'),
        linkUrlHint: t('admin.richText.linkUrlHint'),
        linkSubmit: t('admin.richText.linkSubmit'),
        linkCancel: t('admin.richText.linkCancel'),
        linkClose: t('admin.richText.linkClose'),
        linkInvalid: t('admin.richText.linkInvalid'),
        fullPreview: {
            open: t('editor.fullPreview'),
            title: t('editor.previewTitle'),
            close: t('actions.close'),
        },
    };
}
