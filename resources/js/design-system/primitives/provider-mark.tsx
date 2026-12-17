import { cn } from '@/lib/utils';

type ProviderMarkSize = 'default' | 'lg';

export type ProviderMarkProps = {
    provider: 'google' | 'github';
    size?: ProviderMarkSize;
    className?: never;
    style?: never;
};

const sizeMap: Record<ProviderMarkSize, string> = {
    default: 'size-4',
    lg: 'size-5',
};

/**
 * Brand mark of a sign-in provider. Decorative: the name always comes from
 * the text next to it. Google keeps its own colours in both themes; GitHub is
 * a mask filled with the foreground token, so dark mode needs no extra rule.
 */
export function ProviderMark({
    provider,
    size = 'default',
}: ProviderMarkProps) {
    if (provider === 'google') {
        return (
            <img
                src="/images/brands/google.png"
                alt=""
                aria-hidden="true"
                className={cn('shrink-0', sizeMap[size])}
            />
        );
    }

    return (
        <span
            aria-hidden="true"
            className={cn(
                'inline-block shrink-0 bg-foreground [mask:url(/images/brands/github.svg)_center/contain_no-repeat]',
                sizeMap[size],
            )}
        />
    );
}
