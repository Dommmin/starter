import { Check, Copy } from 'lucide-react';
import {
    Children,
    type ComponentPropsWithoutRef,
    isValidElement,
    type ReactElement,
    type ReactNode,
    useRef,
    useState,
} from 'react';

export type MarkdownCodeBlockLabels = {
    copy: string;
    copied: string;
};

type CodeChildProps = { className?: string };

function languageOf(children: ReactNode): string | null {
    const child = Children.toArray(children).find(
        (node): node is ReactElement<CodeChildProps> => isValidElement(node),
    );
    const match = (child?.props.className ?? '').match(/language-([\w-]+)/);

    return match ? match[1] : null;
}

/**
 * `<pre>` of the markdown renderer: keeps the highlighted output as it is
 * and adds the language label and a copy-to-clipboard button. The button
 * appears on hover and on keyboard focus.
 */
export function MarkdownCodeBlock({
    children,
    labels,
    ...rest
}: ComponentPropsWithoutRef<'pre'> & {
    node?: unknown;
    labels: MarkdownCodeBlockLabels;
}) {
    const preRef = useRef<HTMLPreElement>(null);
    const [copied, setCopied] = useState(false);
    const language = languageOf(children);

    const copy = async () => {
        const code = preRef.current?.textContent ?? '';

        try {
            await navigator.clipboard.writeText(code);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard access can be denied; the code stays selectable.
        }
    };

    return (
        <div className="group relative my-6">
            <div className="absolute top-2 right-2 flex items-center gap-2">
                {language && (
                    <span className="rounded-sm bg-surface-raised px-1.5 py-0.5 font-mono text-xs text-muted-foreground uppercase">
                        {language}
                    </span>
                )}
                <button
                    type="button"
                    onClick={copy}
                    aria-label={copied ? labels.copied : labels.copy}
                    className="flex items-center gap-1 rounded-sm bg-surface-raised px-2 py-1 text-xs text-muted-foreground opacity-0 transition group-hover:opacity-100 hover:text-foreground focus-visible:opacity-100"
                >
                    {copied ? (
                        <Check aria-hidden="true" className="size-3" />
                    ) : (
                        <Copy aria-hidden="true" className="size-3" />
                    )}
                    {copied ? labels.copied : labels.copy}
                </button>
            </div>
            <pre ref={preRef} {...rest}>
                {children}
            </pre>
        </div>
    );
}
