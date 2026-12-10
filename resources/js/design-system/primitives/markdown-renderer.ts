type MarkdownRenderer = typeof import('./markdown-content').MarkdownContent;

let markdownRenderer: MarkdownRenderer | null = null;

/**
 * Load the markdown renderer (react-markdown, rehype, highlight.js) ahead of
 * rendering. The page resolver awaits it for a page whose props carry a
 * markdown body, on the server and before hydration, so the body is in the
 * first HTML while pages without markdown never download the renderer.
 *
 * Kept apart from `ContentBody`: the page resolver is part of the entry chunk,
 * so importing that component would pull the rich text renderer and its CSS
 * into every page.
 */
export async function preloadMarkdownContent(): Promise<void> {
    markdownRenderer ??= (await import('./markdown-content')).MarkdownContent;
}

/** The renderer, once `preloadMarkdownContent` has resolved. */
export function loadedMarkdownRenderer(): MarkdownRenderer | null {
    return markdownRenderer;
}

export type { MarkdownRenderer };
