import { useState, type ReactNode, type SyntheticEvent } from 'react';
import { createPortal } from 'react-dom';
import { usePublicRoot } from '@/hooks/use-public-root';
import { cn } from '@/lib/utils';

/** Render the preview at an actual viewport width so media queries respond. */
export function ViewportPreview({
    title,
    viewport,
    children,
}: {
    title: string;
    viewport: 'mobile' | 'desktop';
    children: ReactNode;
}) {
    const markRoot = usePublicRoot();
    const [frameBody, setFrameBody] = useState<HTMLElement | null>(null);

    function load(event: SyntheticEvent<HTMLIFrameElement>) {
        const frame = event.currentTarget.contentDocument;
        if (!frame) {
            return;
        }

        markRoot(frame.documentElement);
        frame.body.className = document.body.className;
        frame.head.replaceChildren(
            ...Array.from(
                document.head.querySelectorAll(
                    'link[rel="stylesheet"], style[nonce], style[data-vite-dev-id]',
                ),
                (stylesheet) => {
                    const copy = frame.importNode(stylesheet, true);
                    if (stylesheet instanceof HTMLStyleElement) {
                        (copy as HTMLStyleElement).nonce = stylesheet.nonce;
                    }

                    return copy;
                },
            ),
        );
        setFrameBody(frame.body);
    }

    return (
        <div className="overflow-auto rounded-lg border border-border-subtle bg-surface-subtle">
            <iframe
                title={title}
                srcDoc="<!doctype html><html><head></head><body></body></html>"
                sandbox="allow-same-origin"
                onLoad={load}
                className={cn(
                    'mx-auto block h-[56dvh] max-w-none bg-background',
                    viewport === 'mobile'
                        ? 'w-[360px] max-sm:[zoom:0.72]'
                        : 'w-[1024px] [zoom:0.62]',
                )}
            />
            {frameBody && createPortal(children, frameBody)}
        </div>
    );
}
