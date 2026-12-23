/**
 * `data-slot` names that the custom CSS of a theme may lean on.
 * `welcome.sections.test.tsx` looks for each of them on a public page.
 */
export const CSS_SLOTS = [
    'site-header',
    'site-logo',
    'page-hero',
    'section',
    'surface',
    'card',
    'button',
    'contact-form',
    'site-footer',
] as const;

/**
 * Missing where the opening section lies on a photo: theme decoration would
 * cover it, so that layout has no hooks. The hint in the editor says so.
 */
export const CSS_SLOTS_MISSING_ON_PHOTO = [
    'site-header',
    'page-hero',
] as const satisfies readonly (typeof CSS_SLOTS)[number][];

/** A rule that shows how to use one of them. */
export const CSS_EXAMPLE =
    "[data-slot='page-hero'] h1 { text-transform: uppercase; }";

/** Translation key of a name: `page-hero` is `pageHero`. */
export function slotLabelKey(slot: (typeof CSS_SLOTS)[number]): string {
    const name = slot.replace(/-([a-z])/g, (_, letter: string) =>
        letter.toUpperCase(),
    );

    return `admin.themes.advanced.slots.${name}`;
}
