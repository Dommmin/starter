<?php

namespace App\Themes;

use InvalidArgumentException;

/**
 * Measures the WCAG AA pairs of the public site on the variables of one mode,
 * as ThemeStylesheet::resolved() returns them: 4.5:1 for text, 3:1 for field
 * borders and the focus ring.
 */
class ThemeContrast
{
    private const array TEXT_PAIRS = [
        ['--foreground', '--background'],
        ['--card-foreground', '--card'],
        ['--popover-foreground', '--popover'],
        ['--primary-foreground', '--primary'],
        ['--secondary-foreground', '--secondary'],
        ['--muted-foreground', '--background'],
        ['--muted-foreground', '--muted'],
        ['--muted-foreground', '--card'],
        ['--accent-foreground', '--accent'],
        ['--destructive-foreground', '--destructive'],
        ['--brand-text', '--background'],
        ['--surface-emphasis-foreground', '--surface-emphasis'],
        ['--status-danger', '--background'],
        ['--status-warning', '--background'],
        ['--status-info', '--background'],
    ];

    private const array EDGE_PAIRS = [
        ['--input', '--background'],
        ['--ring', '--background'],
    ];

    /** How many var() references are followed before giving up on a loop. */
    private const int DEPTH = 20;

    /**
     * @param  array<string, string>  $variables
     * @return list<array{front: string, back: string, ratio: float, minimum: float}>
     *
     * @throws InvalidArgumentException when a token is missing or unreadable
     */
    public function failures(array $variables): array
    {
        $failures = [];

        foreach ([[self::TEXT_PAIRS, 4.5], [self::EDGE_PAIRS, 3.0]] as [$pairs, $minimum]) {
            foreach ($pairs as [$front, $back]) {
                $ratio = $this->color($front, $variables)->contrast($this->color($back, $variables));

                if ($ratio < $minimum) {
                    $failures[] = ['front' => $front, 'back' => $back, 'ratio' => $ratio, 'minimum' => $minimum];
                }
            }
        }

        return $failures;
    }

    /**
     * The colour of a token, with var() and calc() resolved.
     *
     * @param  array<string, string>  $variables
     *
     * @throws InvalidArgumentException when the token is missing or unreadable
     */
    public function color(string $token, array $variables): Color
    {
        $value = $this->value($token, $variables);

        for ($depth = 0; preg_match('/var\((--[a-z0-9-]+)\)/', $value, $reference) === 1; $depth++) {
            if ($depth === self::DEPTH) {
                throw new InvalidArgumentException("Token {$token} refers to itself.");
            }

            $value = str_replace($reference[0], $this->value($reference[1], $variables), $value);
        }

        // Innermost first, until no calc() of two numbers is left.
        do {
            $value = (string) preg_replace_callback(
                '/calc\(\s*(-?[\d.]+)\s*([+-])\s*(-?[\d.]+)\s*\)/',
                fn (array $sum): string => (string) ($sum[2] === '+' ? (float) $sum[1] + (float) $sum[3] : (float) $sum[1] - (float) $sum[3]),
                $value,
                count: $resolved,
            );
        } while ($resolved > 0);

        try {
            return Color::parse($value);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException("Token {$token}: {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function value(string $token, array $variables): string
    {
        if (! isset($variables[$token])) {
            throw new InvalidArgumentException("Token {$token} is missing.");
        }

        return trim((string) preg_replace('/\s+/', ' ', $variables[$token]));
    }
}
