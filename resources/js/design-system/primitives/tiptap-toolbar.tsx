import { NodeSelection } from '@tiptap/pm/state';
import { useEditorState, type Editor } from '@tiptap/react';
import {
    BetweenHorizontalEnd,
    BetweenVerticalEnd,
    Bold,
    Code,
    FoldHorizontal,
    FoldVertical,
    Grid2x2X,
    Images,
    Info,
    MousePointerClick,
    Pencil,
    Heading2,
    Heading3,
    Heading4,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    Minus,
    PanelTop,
    Quote,
    SquareCode,
    Strikethrough,
    Table,
    TextAlignCenter,
    TextAlignEnd,
    TextAlignStart,
    TriangleAlert,
    Underline,
    Video,
    Unlink,
    type LucideIcon,
} from 'lucide-react';
import { lazy, Suspense, useRef, useState, type KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';
import { FormDialog } from './form-dialog';
import type { RichTextBlockDialog } from './rich-text-block-dialogs';
import {
    isAllowedRichTextHref,
    isAllowedSiteHref,
    type RichTextFieldLabels,
    type RichTextImagePicker,
    type RichTextLinkPicker,
} from './rich-text-document';
import { RichTextLinkSearch } from './rich-text-link-search';
import { TextField } from './text-field';

const RichTextImageDialog = lazy(() =>
    import('./rich-text-image-dialog').then((module) => ({
        default: module.RichTextImageDialog,
    })),
);

const RichTextBlockDialogs = lazy(() =>
    import('./rich-text-block-dialogs').then((module) => ({
        default: module.RichTextBlockDialogs,
    })),
);

type ToolKey =
    | 'heading2'
    | 'heading3'
    | 'heading4'
    | 'bold'
    | 'italic'
    | 'underline'
    | 'strike'
    | 'code'
    | 'codeBlock'
    | 'alignLeft'
    | 'alignCenter'
    | 'alignRight'
    | 'bulletList'
    | 'orderedList'
    | 'blockquote'
    | 'horizontalRule'
    | 'table'
    | 'tableAddRow'
    | 'tableAddColumn'
    | 'tableDeleteRow'
    | 'tableDeleteColumn'
    | 'tableToggleHeader'
    | 'tableDelete'
    | 'link'
    | 'unlink'
    | 'image'
    | 'edit'
    | BlockToolKey;

type BlockToolKey =
    | 'calloutInfo'
    | 'calloutWarning'
    | 'ctaButton'
    | 'gallery'
    | 'video';

/** Blocks whose settings can be changed after inserting. */
type EditableBlock = 'image' | 'ctaButton' | 'video';

function selectedBlock(editor: Editor): EditableBlock | null {
    const { selection } = editor.state;

    if (!(selection instanceof NodeSelection)) {
        return null;
    }

    const { name } = selection.node.type;

    return name === 'image' || name === 'ctaButton' || name === 'video'
        ? name
        : null;
}

type ToolbarItem = {
    key: ToolKey;
    icon: LucideIcon;
    /** Present only for toggle buttons; rendered as `aria-pressed`. */
    pressed?: boolean;
    disabled?: boolean;
    shortcut?: string;
    opensDialog?: boolean;
    run: (editor: Editor) => void;
};

type ActiveState = Record<
    | 'heading2'
    | 'heading3'
    | 'heading4'
    | 'bold'
    | 'italic'
    | 'underline'
    | 'strike'
    | 'code'
    | 'codeBlock'
    | 'alignCenter'
    | 'alignRight'
    | 'bulletList'
    | 'orderedList'
    | 'blockquote'
    | 'table'
    | 'link'
    | 'calloutInfo'
    | 'calloutWarning',
    boolean
> & { editable: EditableBlock | null };

function selectActiveState(editor: Editor | null): ActiveState | null {
    if (!editor) {
        return null;
    }

    return {
        heading2: editor.isActive('heading', { level: 2 }),
        heading3: editor.isActive('heading', { level: 3 }),
        heading4: editor.isActive('heading', { level: 4 }),
        bold: editor.isActive('bold'),
        italic: editor.isActive('italic'),
        underline: editor.isActive('underline'),
        strike: editor.isActive('strike'),
        code: editor.isActive('code'),
        codeBlock: editor.isActive('codeBlock'),
        alignCenter: editor.isActive({ textAlign: 'center' }),
        alignRight: editor.isActive({ textAlign: 'right' }),
        bulletList: editor.isActive('bulletList'),
        orderedList: editor.isActive('orderedList'),
        blockquote: editor.isActive('blockquote'),
        table: editor.isActive('table'),
        link: editor.isActive('link'),
        calloutInfo: editor.isActive('callout', { tone: 'info' }),
        calloutWarning: editor.isActive('callout', { tone: 'warning' }),
        editable: selectedBlock(editor),
    };
}

export type TiptapToolbarProps = {
    /** Editor the toolbar drives; null until Tiptap has mounted. */
    editor: Editor | null;
    /** Id of the editable surface, linked with `aria-controls`. */
    targetId: string;
    /** Prefix of the dialog field names. */
    name: string;
    labels: RichTextFieldLabels;
    imagePicker?: RichTextImagePicker;
    /** Search of own content in the link and button dialogs (`extended`). */
    linkPicker?: RichTextLinkPicker;
    disabled: boolean;
    /**
     * Adds the tools of the rich text schema that markdown cannot store:
     * underline, code block, alignment and tables. Off by default.
     */
    extended?: boolean;
};

/**
 * Formatting toolbar shared by the rich text and the markdown editor: labelled
 * buttons with a roving tab stop, `aria-pressed` toggles, Tiptap keyboard
 * shortcuts, a link dialog (http(s)/mailto, in rich text also site paths and a
 * search of own content) and the DAM image picker. A selected image, button or
 * video gets an edit button. It offers headings 2-4 in both editors; other levels stay in the
 * markdown source. The rich text editor (`extended`) also gets underline, code
 * block, alignment and table tools; the table editing group appears while the
 * selection is inside a table.
 */
export function TiptapToolbar({
    editor,
    targetId,
    name,
    labels,
    imagePicker,
    linkPicker,
    disabled,
    extended = false,
}: TiptapToolbarProps) {
    const active = useEditorState({
        editor,
        selector: ({ editor: current }) => selectActiveState(current),
    });

    const [linkDialogOpen, setLinkDialogOpen] = useState(false);
    const [imageDialogOpen, setImageDialogOpen] = useState(false);
    /** The picker chunk is fetched on first use and then stays mounted. */
    const [imageDialogLoaded, setImageDialogLoaded] = useState(false);
    /** Where the picked image goes: on its own or into a gallery. */
    const [imageTarget, setImageTarget] = useState<'image' | 'gallery'>(
        'image',
    );
    const [blockDialog, setBlockDialog] = useState<RichTextBlockDialog | null>(
        null,
    );
    const [blockDialogLoaded, setBlockDialogLoaded] = useState(false);
    const blocks = extended ? labels.blocks : undefined;
    const ownContent = extended ? linkPicker : undefined;
    const [editedImage, setEditedImage] = useState<{
        mediaId: number;
        alt: string;
        caption: string;
    }>();
    const [editedBlock, setEditedBlock] = useState<{
        text: string;
        url: string;
    }>();

    function openImageDialog(target: 'image' | 'gallery') {
        setEditedImage(undefined);
        setImageTarget(target);
        setImageDialogLoaded(true);
        setImageDialogOpen(true);
    }

    function openBlockDialog(
        dialog: RichTextBlockDialog,
        current?: { text: string; url: string },
    ) {
        setEditedBlock(current);
        setBlockDialog(dialog);
        setBlockDialogLoaded(true);
    }

    function editSelectedBlock(current: Editor) {
        const type = selectedBlock(current);

        if (type === null) {
            return;
        }

        const attrs = current.getAttributes(type);

        if (type === 'image') {
            openImageDialog('image');
            setEditedImage({
                mediaId: Number(attrs.mediaId),
                alt: String(attrs.alt ?? ''),
                caption: String(attrs.caption ?? ''),
            });
            return;
        }

        openBlockDialog(
            type,
            type === 'ctaButton'
                ? { text: String(attrs.label), url: String(attrs.href) }
                : {
                      text: '',
                      url:
                          attrs.provider === 'vimeo'
                              ? `https://vimeo.com/${String(attrs.videoId)}`
                              : `https://www.youtube.com/watch?v=${String(attrs.videoId)}`,
                  },
        );
    }
    const [linkUrl, setLinkUrl] = useState('');
    const [linkError, setLinkError] = useState<string | undefined>();

    function openLinkDialog(current: Editor) {
        const href: unknown = current.getAttributes('link').href;
        setLinkUrl(typeof href === 'string' ? href : '');
        setLinkError(undefined);
        setLinkDialogOpen(true);
    }

    function submitLink() {
        if (!editor) {
            return;
        }

        const href = linkUrl.trim();

        if (href === '') {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
            setLinkDialogOpen(false);
            return;
        }

        const isAllowed = extended ? isAllowedSiteHref : isAllowedRichTextHref;

        if (!isAllowed(href)) {
            setLinkError(ownContent?.labels.invalid ?? labels.linkInvalid);
            return;
        }

        editor.chain().focus().extendMarkRange('link').setLink({ href }).run();
        setLinkDialogOpen(false);
    }

    const items: ToolbarItem[][] = [
        [
            {
                key: 'heading2',
                icon: Heading2,
                pressed: active?.heading2 ?? false,
                shortcut: 'Control+Alt+2 Meta+Alt+2',
                run: (current) =>
                    current.chain().focus().toggleHeading({ level: 2 }).run(),
            },
            {
                key: 'heading3',
                icon: Heading3,
                pressed: active?.heading3 ?? false,
                shortcut: 'Control+Alt+3 Meta+Alt+3',
                run: (current) =>
                    current.chain().focus().toggleHeading({ level: 3 }).run(),
            },
            {
                key: 'heading4',
                icon: Heading4,
                pressed: active?.heading4 ?? false,
                shortcut: 'Control+Alt+4 Meta+Alt+4',
                run: (current) =>
                    current.chain().focus().toggleHeading({ level: 4 }).run(),
            },
        ],
        [
            {
                key: 'bold',
                icon: Bold,
                pressed: active?.bold ?? false,
                shortcut: 'Control+B Meta+B',
                run: (current) => current.chain().focus().toggleBold().run(),
            },
            {
                key: 'italic',
                icon: Italic,
                pressed: active?.italic ?? false,
                shortcut: 'Control+I Meta+I',
                run: (current) => current.chain().focus().toggleItalic().run(),
            },
            ...(extended
                ? [
                      {
                          key: 'underline' as const,
                          icon: Underline,
                          pressed: active?.underline ?? false,
                          shortcut: 'Control+U Meta+U',
                          run: (current: Editor) =>
                              current.chain().focus().toggleUnderline().run(),
                      },
                  ]
                : []),
            {
                key: 'strike',
                icon: Strikethrough,
                pressed: active?.strike ?? false,
                shortcut: 'Control+Shift+S Meta+Shift+S',
                run: (current) => current.chain().focus().toggleStrike().run(),
            },
            {
                key: 'code',
                icon: Code,
                pressed: active?.code ?? false,
                shortcut: 'Control+E Meta+E',
                run: (current) => current.chain().focus().toggleCode().run(),
            },
            ...(extended
                ? [
                      {
                          key: 'codeBlock' as const,
                          icon: SquareCode,
                          pressed: active?.codeBlock ?? false,
                          shortcut: 'Control+Alt+C Meta+Alt+C',
                          run: (current: Editor) =>
                              current.chain().focus().toggleCodeBlock().run(),
                      },
                  ]
                : []),
        ],
        ...(extended
            ? [
                  [
                      {
                          key: 'alignLeft' as const,
                          icon: TextAlignStart,
                          pressed:
                              !(active?.alignCenter ?? false) &&
                              !(active?.alignRight ?? false),
                          run: (current: Editor) =>
                              current.chain().focus().setTextAlign(null).run(),
                      },
                      {
                          key: 'alignCenter' as const,
                          icon: TextAlignCenter,
                          pressed: active?.alignCenter ?? false,
                          run: (current: Editor) =>
                              current
                                  .chain()
                                  .focus()
                                  .setTextAlign('center')
                                  .run(),
                      },
                      {
                          key: 'alignRight' as const,
                          icon: TextAlignEnd,
                          pressed: active?.alignRight ?? false,
                          run: (current: Editor) =>
                              current
                                  .chain()
                                  .focus()
                                  .setTextAlign('right')
                                  .run(),
                      },
                  ],
              ]
            : []),
        [
            {
                key: 'bulletList',
                icon: List,
                pressed: active?.bulletList ?? false,
                shortcut: 'Control+Shift+8 Meta+Shift+8',
                run: (current) =>
                    current.chain().focus().toggleBulletList().run(),
            },
            {
                key: 'orderedList',
                icon: ListOrdered,
                pressed: active?.orderedList ?? false,
                shortcut: 'Control+Shift+7 Meta+Shift+7',
                run: (current) =>
                    current.chain().focus().toggleOrderedList().run(),
            },
            {
                key: 'blockquote',
                icon: Quote,
                pressed: active?.blockquote ?? false,
                shortcut: 'Control+Shift+B Meta+Shift+B',
                run: (current) =>
                    current.chain().focus().toggleBlockquote().run(),
            },
            {
                key: 'horizontalRule',
                icon: Minus,
                run: (current) =>
                    current.chain().focus().setHorizontalRule().run(),
            },
            ...(extended
                ? [
                      {
                          key: 'table' as const,
                          icon: Table,
                          disabled: active?.table ?? false,
                          run: (current: Editor) =>
                              current
                                  .chain()
                                  .focus()
                                  .insertTable({
                                      rows: 3,
                                      cols: 3,
                                      withHeaderRow: true,
                                  })
                                  .run(),
                      },
                  ]
                : []),
        ],
        [
            {
                key: 'link',
                icon: Link2,
                opensDialog: true,
                run: openLinkDialog,
            },
            {
                key: 'unlink',
                icon: Unlink,
                disabled: !(active?.link ?? false),
                run: (current) =>
                    current
                        .chain()
                        .focus()
                        .extendMarkRange('link')
                        .unsetLink()
                        .run(),
            },
        ],
        ...(extended && (active?.table ?? false)
            ? [
                  [
                      {
                          key: 'tableAddRow' as const,
                          icon: BetweenHorizontalEnd,
                          run: (current: Editor) =>
                              current.chain().focus().addRowAfter().run(),
                      },
                      {
                          key: 'tableAddColumn' as const,
                          icon: BetweenVerticalEnd,
                          run: (current: Editor) =>
                              current.chain().focus().addColumnAfter().run(),
                      },
                      {
                          key: 'tableDeleteRow' as const,
                          icon: FoldVertical,
                          run: (current: Editor) =>
                              current.chain().focus().deleteRow().run(),
                      },
                      {
                          key: 'tableDeleteColumn' as const,
                          icon: FoldHorizontal,
                          run: (current: Editor) =>
                              current.chain().focus().deleteColumn().run(),
                      },
                      {
                          key: 'tableToggleHeader' as const,
                          icon: PanelTop,
                          run: (current: Editor) =>
                              current.chain().focus().toggleHeaderRow().run(),
                      },
                      {
                          key: 'tableDelete' as const,
                          icon: Grid2x2X,
                          run: (current: Editor) =>
                              current.chain().focus().deleteTable().run(),
                      },
                  ],
              ]
            : []),
        ...(imagePicker
            ? [
                  [
                      {
                          key: 'image' as const,
                          icon: ImagePlus,
                          opensDialog: true,
                          run: () => openImageDialog('image'),
                      },
                      ...(blocks
                          ? [
                                {
                                    key: 'gallery' as const,
                                    icon: Images,
                                    opensDialog: true,
                                    run: () => openImageDialog('gallery'),
                                },
                            ]
                          : []),
                  ],
              ]
            : []),
        ...(blocks &&
        active?.editable &&
        (active.editable !== 'image' || imagePicker)
            ? [
                  [
                      {
                          key: 'edit' as const,
                          icon: Pencil,
                          opensDialog: true,
                          run: editSelectedBlock,
                      },
                  ],
              ]
            : []),
        ...(blocks
            ? [
                  [
                      {
                          key: 'calloutInfo' as const,
                          icon: Info,
                          pressed: active?.calloutInfo ?? false,
                          run: (current: Editor) =>
                              current
                                  .chain()
                                  .focus()
                                  .toggleCallout('info')
                                  .run(),
                      },
                      {
                          key: 'calloutWarning' as const,
                          icon: TriangleAlert,
                          pressed: active?.calloutWarning ?? false,
                          run: (current: Editor) =>
                              current
                                  .chain()
                                  .focus()
                                  .toggleCallout('warning')
                                  .run(),
                      },
                      {
                          key: 'ctaButton' as const,
                          icon: MousePointerClick,
                          opensDialog: true,
                          run: () => openBlockDialog('ctaButton'),
                      },
                      {
                          key: 'video' as const,
                          icon: Video,
                          opensDialog: true,
                          run: () => openBlockDialog('video'),
                      },
                  ],
              ]
            : []),
    ];

    function labelOf(key: ToolKey): string {
        switch (key) {
            case 'image':
                return imagePicker?.labels.image ?? '';
            case 'edit':
            case 'calloutInfo':
            case 'calloutWarning':
            case 'ctaButton':
            case 'gallery':
            case 'video':
                return blocks?.[key] ?? '';
            default:
                return labels[key];
        }
    }

    const toolbarDisabled = disabled || !editor;
    const enabledKeys = items
        .flat()
        .filter((item) => !item.disabled)
        .map((item) => item.key);
    const [focusKey, setFocusKey] = useState<ToolKey>('heading2');
    const tabStopKey = enabledKeys.includes(focusKey)
        ? focusKey
        : enabledKeys[0];
    const toolbarRef = useRef<HTMLDivElement>(null);

    function handleToolbarKeyDown(event: KeyboardEvent<HTMLDivElement>) {
        const buttons = Array.from(
            toolbarRef.current?.querySelectorAll<HTMLButtonElement>(
                'button:not(:disabled)',
            ) ?? [],
        );
        const current = buttons.indexOf(
            document.activeElement as HTMLButtonElement,
        );

        if (buttons.length === 0 || current === -1) {
            return;
        }

        const targets: Record<string, number> = {
            ArrowRight: (current + 1) % buttons.length,
            ArrowLeft: (current - 1 + buttons.length) % buttons.length,
            Home: 0,
            End: buttons.length - 1,
        };
        const target = targets[event.key];

        if (target !== undefined) {
            event.preventDefault();
            buttons[target]?.focus();
        }
    }

    return (
        <>
            <div
                ref={toolbarRef}
                role="toolbar"
                aria-label={labels.toolbar}
                aria-controls={targetId}
                onKeyDown={handleToolbarKeyDown}
                className="flex flex-wrap items-center gap-1 border-b border-input bg-surface-subtle p-1"
            >
                {items.map((group, groupIndex) => (
                    <div key={groupIndex} className="flex items-center">
                        {groupIndex > 0 && (
                            <span
                                aria-hidden="true"
                                className="mr-1 h-6 w-px bg-border"
                            />
                        )}
                        {group.map((item) => {
                            const Icon = item.icon;
                            const itemLabel = labelOf(item.key);

                            return (
                                <button
                                    key={item.key}
                                    type="button"
                                    aria-label={itemLabel}
                                    title={itemLabel}
                                    aria-pressed={item.pressed}
                                    aria-haspopup={
                                        item.opensDialog ? 'dialog' : undefined
                                    }
                                    aria-keyshortcuts={item.shortcut}
                                    tabIndex={item.key === tabStopKey ? 0 : -1}
                                    disabled={toolbarDisabled || item.disabled}
                                    onFocus={() => setFocusKey(item.key)}
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => {
                                        if (editor) {
                                            item.run(editor);
                                        }
                                    }}
                                    className={cn(
                                        'inline-flex size-11 items-center justify-center rounded-md text-foreground transition-colors',
                                        'hover:bg-accent hover:text-accent-foreground',
                                        'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        'disabled:pointer-events-none disabled:opacity-50',
                                        'aria-pressed:bg-accent aria-pressed:text-accent-foreground',
                                    )}
                                >
                                    <Icon
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            );
                        })}
                    </div>
                ))}
            </div>
            <FormDialog
                open={linkDialogOpen}
                onOpenChange={setLinkDialogOpen}
                title={labels.linkDialogTitle}
                submitLabel={labels.linkSubmit}
                cancelLabel={labels.linkCancel}
                closeLabel={labels.linkClose}
                onSubmit={submitLink}
            >
                {ownContent && linkDialogOpen && (
                    <RichTextLinkSearch
                        name={name}
                        picker={ownContent}
                        selected={linkUrl}
                        onPick={(option) => {
                            setLinkUrl(option.url);
                            setLinkError(undefined);
                        }}
                    />
                )}
                <TextField
                    name={`${name}-link-url`}
                    // A site path is not a valid `url` input value.
                    type={extended ? 'text' : 'url'}
                    label={labels.linkUrlLabel}
                    description={
                        ownContent?.labels.urlHint ?? labels.linkUrlHint
                    }
                    value={linkUrl}
                    onChange={(next) => {
                        setLinkUrl(next);
                        setLinkError(undefined);
                    }}
                    error={linkError}
                    autoComplete="url"
                />
            </FormDialog>
            {imagePicker && imageDialogLoaded && (
                <Suspense fallback={null}>
                    <RichTextImageDialog
                        open={imageDialogOpen}
                        onOpenChange={setImageDialogOpen}
                        name={name}
                        picker={imagePicker}
                        initial={editedImage}
                        submitLabel={editedImage && blocks?.save}
                        caption={
                            blocks && {
                                label: blocks.captionLabel,
                                hint: blocks.captionHint,
                            }
                        }
                        onInsert={(attrs) => {
                            const chain = editor?.chain().focus();
                            const node = { type: 'image', attrs };

                            if (editedImage) {
                                chain
                                    ?.updateAttributes('image', {
                                        caption: '',
                                        ...attrs,
                                    })
                                    .run();
                                return;
                            }

                            if (imageTarget === 'gallery') {
                                chain?.addGalleryImage(attrs).run();
                                return;
                            }

                            // The markdown editor has no block commands.
                            (blocks
                                ? chain?.insertBlock(node)
                                : chain?.insertContent(node)
                            )?.run();
                        }}
                    />
                </Suspense>
            )}
            {blocks && blockDialogLoaded && (
                <Suspense fallback={null}>
                    <RichTextBlockDialogs
                        editor={editor}
                        name={name}
                        open={blockDialog}
                        onClose={() => setBlockDialog(null)}
                        labels={labels}
                        blocks={blocks}
                        linkPicker={ownContent}
                        initial={editedBlock}
                    />
                </Suspense>
            )}
        </>
    );
}
