import { createContext, useContext } from 'react';

/**
 * Whether internal links load their page as soon as the pointer rests on
 * them. On for the public frame (`PublicChrome`); off in the panel, where a
 * page fetched ahead could show a list from before the last edit.
 */
export const PrefetchByDefault = createContext(false);

/** The link's own choice, or the default of the frame around it. */
export function usePrefetch(explicit?: boolean): boolean {
    const byDefault = useContext(PrefetchByDefault);

    return explicit ?? byDefault;
}
