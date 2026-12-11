import { isAllowedHref } from '@/lib/markdown/allowed-href';

/**
 * Shared rich text contract (types and link allowlist) used by `RichTextField`,
 * its lazily loaded editor and `ResourceForm`. Free of Tiptap imports so it
 * does not pull the editor into the initial bundle.
 */

/** Inline mark stored in a rich text node (Tiptap/ProseMirror JSON). */
export type RichTextMark = {
    type: string;
    attrs?: Record<string, unknown>;
};

/** Node of a rich text document (Tiptap/ProseMirror JSON). */
export type RichTextNode = {
    type: string;
    attrs?: Record<string, unknown>;
    content?: RichTextNode[];
    marks?: RichTextMark[];
    text?: string;
};

/**
 * Rich text value exchanged with the backend: Tiptap JSON restricted to the
 * allowlisted schema (see `RichTextField`). The server stays the source of
 * validation and sanitisation.
 */
export type RichTextDocument = {
    type: 'doc';
    content?: RichTextNode[];
};

/** Translated toolbar and link-dialog labels, supplied by the screen (i18n). */
export type RichTextFieldLabels = {
    /** Accessible name of the formatting toolbar. */
    toolbar: string;
    heading2: string;
    heading3: string;
    heading4: string;
    bold: string;
    italic: string;
    underline: string;
    strike: string;
    code: string;
    codeBlock: string;
    alignLeft: string;
    alignCenter: string;
    alignRight: string;
    bulletList: string;
    orderedList: string;
    blockquote: string;
    horizontalRule: string;
    /** Inserts a 3×3 table with a header row. */
    table: string;
    tableAddRow: string;
    tableAddColumn: string;
    tableDeleteRow: string;
    tableDeleteColumn: string;
    tableToggleHeader: string;
    tableDelete: string;
    link: string;
    unlink: string;
    linkDialogTitle: string;
    linkUrlLabel: string;
    linkUrlHint: string;
    linkSubmit: string;
    linkCancel: string;
    linkClose: string;
    /** Shown when the URL is not an absolute http(s) or mailto address. */
    linkInvalid: string;
    /** Enables callouts, buttons, galleries, video and image captions. */
    blocks?: RichTextBlockLabels;
    /** Adds a button that opens the whole body in a dialog. */
    fullPreview?: { open: string; title: string; close: string };
};

/** Translated labels of the layout block tools and their dialogs. */
export type RichTextBlockLabels = {
    calloutInfo: string;
    calloutWarning: string;
    ctaButton: string;
    gallery: string;
    video: string;
    captionLabel: string;
    captionHint: string;
    buttonDialogTitle: string;
    buttonLabel: string;
    buttonUrl: string;
    buttonUrlHint: string;
    buttonInvalid: string;
    videoDialogTitle: string;
    videoUrl: string;
    videoUrlHint: string;
    videoInvalid: string;
    submit: string;
    /** Toolbar button shown while an image, button or video is selected. */
    edit: string;
    /** Submit label of a dialog that changes an inserted block. */
    save: string;
};

/** Published page or article offered by the link search. */
export type RichTextLinkOption = {
    title: string;
    /** Path on this site. */
    url: string;
    typeLabel: string;
};

/**
 * Enables searching own content in the link and button dialogs of the rich
 * text editor.
 */
export type RichTextLinkPicker = {
    load: (
        search: string,
        signal: AbortSignal,
    ) => Promise<RichTextLinkOption[]>;
    labels: {
        search: string;
        clear: string;
        results: string;
        loading: string;
        empty: string;
        error: string;
        /** Replaces the hint of the address field. */
        urlHint: string;
        /** Replaces the error of a rejected address. */
        invalid: string;
    };
};

/**
 * Rich text links and buttons also take a path on this site, but not
 * `//host` (mirrors the backend allowlist).
 */
export function isAllowedSiteHref(href: string): boolean {
    // eslint-disable-next-line no-control-regex
    return /^\/(?![/\\])[^\x00-\x20\x7f\\]*$/.test(href) || isAllowedHref(href);
}

/** Markdown links: absolute http(s) and mailto addresses only. */
export function isAllowedRichTextHref(href: string): boolean {
    return isAllowedHref(href);
}

/** Clean DAM image offered by the rich text image picker. */
export type RichTextImageOption = {
    id: number;
    name: string;
    /** Default alternative text stored on the asset. */
    alt: string | null;
    thumbnailUrl: string;
    width: number;
    height: number;
};

/** Translated labels of the image toolbar button and picker dialog. */
export type RichTextImageLabels = {
    /** Toolbar button. */
    image: string;
    dialogTitle: string;
    dialogDescription: string;
    searchLabel: string;
    searchPlaceholder: string;
    searchClear: string;
    listLabel: string;
    loading: string;
    empty: string;
    error: string;
    retry: string;
    selectRequired: string;
    altLabel: string;
    altHint: string;
    submit: string;
    cancel: string;
    close: string;
};

/**
 * Enables inserting images from the DAM. Images are stored as
 * `{ type: 'image', attrs: { mediaId, alt } }`; URLs are never stored.
 */
export type RichTextImagePicker = {
    /** Loads clean images matching the search; rejects on failure. */
    load: (search: string) => Promise<RichTextImageOption[]>;
    /** Editor-only preview URL of an inserted image. */
    previewUrl: (mediaId: number) => string;
    labels: RichTextImageLabels;
};
