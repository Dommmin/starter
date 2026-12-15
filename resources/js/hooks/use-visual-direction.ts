import { usePage } from '@inertiajs/react';

/**
 * Name of the composition of the active theme (`Theme::layout()`). Screens
 * use `useComposition()`; CSS applies through `data-direction`.
 */
export function useVisualDirection(): App.Enums.VisualDirection {
    return usePage().props.direction;
}
