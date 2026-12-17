/**
 * What each composition (`App\Enums\VisualDirection`) chooses on the public
 * screens. Screens ask for a variant, never for the name of a composition,
 * so a new composition built from existing variants is one enum case, one
 * entry here and one stylesheet in `resources/css/compositions`. A new
 * variant is a design system decision (ADR-019).
 */
export type Composition = {
    /** `overlay`: photo behind the copy and the header, when there is one. */
    hero: App.Enums.HeroVariant;
    footer: 'columns' | 'compact' | 'contact';
    /** Projects on the home page. */
    portfolio: 'tiles' | 'covers';
    projectList:
        | 'text-cards'
        | 'cover-cards'
        | 'numbered-cover-cards'
        | 'covers';
    projectDetail: 'column' | 'split' | 'numbered-cards';
    serviceList:
        | 'text-cards'
        | 'numbered-cover-cards'
        | 'numbered-feature'
        | 'numbered-beside-lead';
    serviceDetail: 'column' | 'split';
    /** Call for a quote that closes the catalog pages. */
    quoteCta: 'none' | 'default' | 'inverted';
};

export const compositions: Record<App.Enums.VisualDirection, Composition> = {
    default: {
        footer: 'columns',
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'text-cards',
        projectDetail: 'column',
        serviceList: 'text-cards',
        serviceDetail: 'column',
        quoteCta: 'none',
    },
    clinic: {
        footer: 'contact',
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'cover-cards',
        projectDetail: 'column',
        serviceList: 'numbered-cover-cards',
        serviceDetail: 'split',
        quoteCta: 'none',
    },
    editorial: {
        footer: 'compact',
        hero: 'overlay',
        portfolio: 'covers',
        projectList: 'covers',
        projectDetail: 'split',
        serviceList: 'numbered-feature',
        serviceDetail: 'split',
        quoteCta: 'none',
    },
    industrial: {
        footer: 'columns',
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'numbered-cover-cards',
        projectDetail: 'numbered-cards',
        serviceList: 'numbered-cover-cards',
        serviceDetail: 'column',
        quoteCta: 'inverted',
    },
    professional: {
        footer: 'compact',
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'cover-cards',
        projectDetail: 'column',
        serviceList: 'numbered-beside-lead',
        serviceDetail: 'column',
        quoteCta: 'default',
    },
};

export const heroVariants = [
    'split',
    'overlay',
    'portrait',
    'image-left',
    'text',
] as const satisfies readonly App.Enums.HeroVariant[];

export function resolveHeroVariant(
    variant: App.Enums.HeroVariant | null | undefined,
    themeDefault: App.Enums.HeroVariant,
    hasImage: boolean,
): App.Enums.HeroVariant {
    const selected = variant ?? themeDefault;

    return hasImage || selected === 'text' ? selected : 'split';
}

export function hasOverlayOpening(
    first: App.Data.Home.HomeSectionData | undefined,
    themeDefault: App.Enums.HeroVariant,
): boolean {
    return (
        first?.type === 'hero' &&
        resolveHeroVariant(
            first.content.variant,
            themeDefault,
            first.content.image !== null,
        ) === 'overlay'
    );
}
