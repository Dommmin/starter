<?php

namespace App\Enums;

/**
 * Composition of a theme (rendered as `data-direction` on <html>):
 * typography, shape and rhythm of a whole site, chosen by `Theme::layout()`.
 * A new case is a design system decision.
 */
enum VisualDirection: string
{
    /** The neutral starter look; renders no attribute. */
    case Default = 'default';

    /** Care feel: soft 1rem corners, thin outlined cards without shadows, calm 600 weight headings, no own fonts. */
    case Clinic = 'clinic';

    /** Magazine feel: Fraunces display, full-bleed photos, loose rhythm, sharp corners. */
    case Editorial = 'editorial';

    /** Contractor feel: condensed uppercase headings, dense rhythm, square corners, heavy rules. */
    case Industrial = 'industrial';

    /** Advisory feel: Manrope headings, calm rhythm, soft 0.5rem corners, thin rules. */
    case Professional = 'professional';
}
