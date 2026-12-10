import { Check, Link2, Share2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from '@/i18n';

export type ShareNetwork = 'linkedin' | 'facebook' | 'x' | 'email';

export type ShareButtonsProps = {
    /** Absolute canonical URL of the shared page. */
    url: string;
    title: string;
    networks?: readonly ShareNetwork[];
    className?: never;
    style?: never;
};

const defaultNetworks: readonly ShareNetwork[] = [
    'linkedin',
    'facebook',
    'x',
    'email',
];

const control =
    'inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-(--control-radius) border border-border-subtle px-3 text-sm font-medium text-muted-foreground transition-colors hover:bg-surface-subtle hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none';

function shareHref(network: ShareNetwork, url: string, title: string): string {
    const u = encodeURIComponent(url);

    switch (network) {
        case 'linkedin':
            return `https://www.linkedin.com/sharing/share-offsite/?url=${u}`;
        case 'facebook':
            return `https://www.facebook.com/sharer/sharer.php?u=${u}`;
        case 'x':
            return `https://twitter.com/intent/tweet?url=${u}&text=${encodeURIComponent(title)}`;
        case 'email':
            return `mailto:?subject=${encodeURIComponent(title)}&body=${u}`;
    }
}

const networkNames: Record<Exclude<ShareNetwork, 'email'>, string> = {
    linkedin: 'LinkedIn',
    facebook: 'Facebook',
    x: 'X',
};

/**
 * Sharing links for a page. Plain links without third-party scripts, so no
 * request goes to a network before the visitor follows its link. Copying the
 * address and the device's own share sheet appear where the browser has them.
 */
export function ShareButtons({
    url,
    title,
    networks = defaultNetworks,
}: ShareButtonsProps) {
    const { t } = useTranslation();
    const [canCopy, setCanCopy] = useState(false);
    const [canShare, setCanShare] = useState(false);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        setCanCopy(typeof navigator.clipboard?.writeText === 'function');
        setCanShare(typeof navigator.share === 'function');
    }, []);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const share = async () => {
        try {
            await navigator.share({ title, url });
        } catch {
            // The visitor closed the share sheet.
        }
    };

    return (
        <div
            role="group"
            aria-label={t('share.label')}
            className="flex flex-wrap items-center gap-2"
        >
            {canShare && (
                <button type="button" onClick={share} className={control}>
                    <Share2 aria-hidden="true" className="size-4" />
                    {t('share.device')}
                </button>
            )}
            {networks.map((network) => (
                <a
                    key={network}
                    href={shareHref(network, url, title)}
                    target={network === 'email' ? undefined : '_blank'}
                    rel={
                        network === 'email' ? undefined : 'noopener noreferrer'
                    }
                    aria-label={
                        network === 'email'
                            ? t('share.email')
                            : t('share.on', { network: networkNames[network] })
                    }
                    className={control}
                >
                    {network === 'email'
                        ? t('share.emailShort')
                        : networkNames[network]}
                </a>
            ))}
            {canCopy && (
                <button type="button" onClick={copy} className={control}>
                    {copied ? (
                        <Check aria-hidden="true" className="size-4" />
                    ) : (
                        <Link2 aria-hidden="true" className="size-4" />
                    )}
                    <span aria-live="polite">
                        {copied ? t('share.copied') : t('share.copy')}
                    </span>
                </button>
            )}
        </div>
    );
}
