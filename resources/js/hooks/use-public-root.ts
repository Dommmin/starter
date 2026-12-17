import { useCallback } from 'react';
import { useVisualDirection } from '@/hooks/use-visual-direction';

/**
 * Marks the root element of an embedded document (a preview frame) the way
 * app.blade.php marks a public page: language, theme, light or dark and the
 * composition.
 */
export function usePublicRoot(): (root: HTMLElement) => void {
    const direction = useVisualDirection();

    return useCallback(
        (root) => {
            const page = document.documentElement;
            root.lang = page.lang;
            root.dir = page.dir;
            root.classList.toggle('dark', page.classList.contains('dark'));

            if (page.dataset.theme) {
                root.dataset.theme = page.dataset.theme;
            }

            if (direction && direction !== 'default') {
                root.dataset.direction = direction;
            }
        },
        [direction],
    );
}
