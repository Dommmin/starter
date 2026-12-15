import { compositions, type Composition } from '@/design-system/compositions';
import { useVisualDirection } from '@/hooks/use-visual-direction';

/** Variants the active composition chooses on the public screens. */
export function useComposition(): Composition {
    // A page rendered without the shared props keeps the default look.
    return compositions[useVisualDirection()] ?? compositions.default;
}
