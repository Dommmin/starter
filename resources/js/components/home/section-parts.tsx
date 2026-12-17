import { Button, type StatListItem } from '@/design-system/primitives';

type HomeLink = App.Data.Home.HomeLinkData;

export function toStatItems(
    stats: App.Data.Home.HeroStatData[],
): StatListItem[] {
    return stats.map((stat, index) => ({
        id: `${index}-${stat.label}`,
        value: stat.value,
        label: stat.label,
    }));
}

export function SectionActions({
    primary,
    secondary,
    secondaryVariant = 'outline',
    preview = false,
}: {
    primary: HomeLink | null;
    secondary: HomeLink | null;
    /**
     * `outline` takes the page colours, so on an inverted surface (CTA) it
     * would disappear; `secondary` keeps its own fill there.
     */
    secondaryVariant?: 'outline' | 'secondary';
    preview?: boolean;
}) {
    if (!primary && !secondary) {
        return null;
    }

    // A lone secondary action (e.g. the primary one was dropped for a
    // signed-in viewer) becomes the main action of the section.
    const main = primary ?? secondary;
    const extra = primary ? secondary : null;

    return (
        <>
            {main && (
                <Button
                    variant="primary"
                    size="lg"
                    href={preview ? undefined : main.url}
                >
                    {main.label}
                </Button>
            )}
            {extra && (
                <Button
                    variant={secondaryVariant}
                    size="lg"
                    href={preview ? undefined : extra.url}
                >
                    {extra.label}
                </Button>
            )}
        </>
    );
}
