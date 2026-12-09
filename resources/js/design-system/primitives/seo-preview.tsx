import { CircleAlert, CircleCheck } from 'lucide-react';
import { cn } from '@/lib/utils';

type PreviewFrame = {
    /** Language of the previewed texts. */
    lang: string;
    /** Accessible name, e.g. "Google result preview". */
    label: string;
    className?: never;
    style?: never;
};

export type SearchPreviewProps = PreviewFrame & {
    device: 'desktop' | 'mobile';
    siteName: string;
    /** Readable address, e.g. "https://example.com › about". */
    address: string;
    title: string;
    description: string;
};

/**
 * An approximation of one Google result. A picture for the editor: nothing in
 * it is a link.
 */
export function SearchPreview({
    lang,
    label,
    device,
    siteName,
    address,
    title,
    description,
}: SearchPreviewProps) {
    return (
        <figure
            aria-label={label}
            lang={lang}
            className={cn(
                'flex w-full flex-col gap-1 rounded-lg border border-border-subtle bg-surface-raised p-4 break-words',
                device === 'mobile' ? 'max-w-sm' : 'max-w-2xl',
            )}
        >
            <span className="text-sm">{siteName}</span>
            <span className="text-xs break-all text-muted-foreground">
                {address}
            </span>
            <span
                className={cn(
                    'text-lg leading-snug text-primary',
                    device === 'desktop' ? 'line-clamp-1' : 'line-clamp-2',
                )}
            >
                {title}
            </span>
            <span className="text-sm text-muted-foreground">{description}</span>
        </figure>
    );
}

export type SharePreviewProps = PreviewFrame & {
    /** Image address; `null` shows the placeholder text. */
    image: string | null;
    noImageLabel: string;
    domain: string;
    title: string;
    description: string;
};

/** An approximation of the card social networks and chats build from a link. */
export function SharePreview({
    lang,
    label,
    image,
    noImageLabel,
    domain,
    title,
    description,
}: SharePreviewProps) {
    return (
        <figure
            aria-label={label}
            lang={lang}
            className="w-full max-w-md overflow-hidden rounded-lg border border-border-subtle bg-surface-raised break-words"
        >
            <div className="flex aspect-[1200/630] items-center justify-center bg-surface-subtle text-sm text-muted-foreground">
                {image ? (
                    <img
                        src={image}
                        alt=""
                        className="size-full object-cover"
                    />
                ) : (
                    noImageLabel
                )}
            </div>
            <div className="flex flex-col gap-1 p-3">
                <span className="text-xs text-muted-foreground uppercase">
                    {domain}
                </span>
                <span className="line-clamp-2 text-sm font-semibold">
                    {title}
                </span>
                <span className="line-clamp-2 text-xs text-muted-foreground">
                    {description}
                </span>
            </div>
        </figure>
    );
}

export type SeoChecklistProps = {
    label: string;
    items: {
        id: string;
        text: string;
        passed: boolean;
        /** Read out before the text: "Done" or "To improve". */
        stateLabel: string;
    }[];
    className?: never;
    style?: never;
};

/** Hints with their state, told by icon and text, never by colour alone. */
export function SeoChecklist({ label, items }: SeoChecklistProps) {
    return (
        <ul aria-label={label} className="flex flex-col gap-2 text-sm">
            {items.map((item) => {
                const Icon = item.passed ? CircleCheck : CircleAlert;

                return (
                    <li key={item.id} className="flex items-start gap-2">
                        <Icon
                            aria-hidden="true"
                            className={cn(
                                'mt-0.5 size-4 shrink-0',
                                item.passed
                                    ? 'text-status-success'
                                    : 'text-status-warning',
                            )}
                        />
                        <span>
                            <span className="sr-only">{item.stateLabel}: </span>
                            {item.text}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
