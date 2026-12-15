import { usePage } from '@inertiajs/react';

/**
 * Composition of the active theme (`Theme::layout()`), for choosing a
 * composition (hero with a full-bleed photo, list as numbered rows). Tokens
 * of the direction need no code: they apply through `data-direction`.
 */
export function useVisualDirection():
    | 'default'
    | 'editorial'
    | 'industrial'
    | 'professional' {
    return usePage().props.direction;
}
