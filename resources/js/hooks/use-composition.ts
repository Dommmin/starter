import { compositions, type Composition } from '@/design-system/compositions';
import { useVisualDirection } from '@/hooks/use-visual-direction';

/** Variants the active composition chooses on the public screens. */
export function useComposition(): Composition {
    return compositions[useVisualDirection()];
}
