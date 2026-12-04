<?php

namespace App\Enums;

/**
 * Visual direction of the public site (rendered as `data-direction` on
 * <html>): composition, typography, shape and rhythm of a whole site, set
 * per installation by `APP_DIRECTION` (no database setting). Accent and the
 * theme stay independent. A new case is a design system decision
 * (docs/foundation/19-commercial-delivery-roadmap.md, phase 3).
 */
enum VisualDirection: string
{
    /** The neutral starter look; renders no attribute. */
    case Default = 'default';

    /** Magazine feel: Fraunces display, full-bleed photos, loose rhythm, sharp corners. */
    case Editorial = 'editorial';

    /** Contractor feel: condensed uppercase headings, dense rhythm, square corners, heavy rules. */
    case Industrial = 'industrial';

    /** Advisory feel: Manrope headings, calm rhythm, soft 0.5rem corners, thin rules. */
    case Professional = 'professional';
}
