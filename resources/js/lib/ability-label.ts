import type { TranslationFunction } from '@/i18n';

/**
 * Label of an ability (`view_any` → “See the list”). An ability the catalog
 * does not know is shown as words: `print_labels` → “Print labels”.
 */
export function abilityLabel(t: TranslationFunction, ability: string): string {
    const key = `admin.roles.abilities.${ability}`;
    const label = t(key);

    if (label !== key) {
        return label;
    }

    const words = ability.replaceAll('_', ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
}
