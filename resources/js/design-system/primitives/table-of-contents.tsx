import { useEffect, useId, useState } from 'react';

export type TableOfContentsProps = {
    /** Translated heading of the box. */
    label: string;
    /** Titles of the second level headings, in document order. */
    headings: string[];
    /** Id of the element that holds the article body. */
    containerId: string;
    className?: never;
    style?: never;
};

/**
 * Contents of an article. The titles come from the server, so the box is part
 * of the first HTML; each becomes a link to the heading at the same position
 * once the page is interactive. When the body does not hold the same number
 * of headings, the titles stay plain.
 */
export function TableOfContents({
    label,
    headings,
    containerId,
}: TableOfContentsProps) {
    const headingId = useId();
    const [anchors, setAnchors] = useState<string[]>([]);

    useEffect(() => {
        // Markdown footnotes add their own heading, absent from the source.
        const nodes = Array.from(
            document.getElementById(containerId)?.querySelectorAll('h2') ?? [],
        ).filter((node) => !node.closest('[data-footnotes]'));

        if (nodes.length !== headings.length) {
            setAnchors([]);

            return;
        }

        setAnchors(
            nodes.map((node, index) => {
                if (node.id === '') {
                    node.id = `section-${index + 1}`;

                    // The browser could not find an id that did not exist yet.
                    if (window.location.hash === `#${node.id}`) {
                        node.scrollIntoView();
                    }
                }

                return node.id;
            }),
        );
    }, [containerId, headings]);

    if (headings.length === 0) {
        return null;
    }

    return (
        <nav
            aria-labelledby={headingId}
            className="rounded-lg border border-border-subtle p-4"
        >
            <h2 id={headingId} className="text-base font-semibold">
                {label}
            </h2>
            <ol className="mt-2 flex flex-col gap-1 text-sm">
                {headings.map((title, index) =>
                    title === '' ? null : (
                        <li key={`${index}-${title}`}>
                            {anchors[index] ? (
                                <a
                                    href={`#${anchors[index]}`}
                                    className="inline-block rounded-sm py-1 underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    {title}
                                </a>
                            ) : (
                                <span className="inline-block py-1">
                                    {title}
                                </span>
                            )}
                        </li>
                    ),
                )}
            </ol>
        </nav>
    );
}
