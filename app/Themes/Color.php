<?php

namespace App\Themes;

use InvalidArgumentException;

/**
 * An opaque colour in OKLCH. It may lie outside sRGB: its luminance is then
 * the one of the clipped colour, as the browser paints it, while css() writes
 * it with less chroma so that nothing is left to clip.
 */
final class Color
{
    /** Lightness steps tried by towards(). */
    private const int STEPS = 200;

    /** How far a linear channel may leave 0..1 through rounding. */
    private const float TOLERANCE = 0.001;

    public function __construct(
        public readonly float $lightness,
        public readonly float $chroma,
        public readonly float $hue,
    ) {}

    /**
     * Reads `#rgb`, `#rrggbb` and `oklch(L C H)` without alpha.
     *
     * @throws InvalidArgumentException
     */
    public static function parse(string $css): self
    {
        $value = trim($css);

        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value, $hex) === 1) {
            $digits = strlen($hex[1]) === 3 ? preg_replace('/./', '$0$0', $hex[1]) : $hex[1];
            [$red, $green, $blue] = array_map(
                fn (string $pair): float => self::linear(hexdec($pair) / 255),
                str_split((string) $digits, 2),
            );

            return self::fromLinear($red, $green, $blue);
        }

        $number = '(-?(?:\d+(?:\.\d+)?|\.\d+))';

        if (preg_match("/^oklch\\(\\s*{$number}(%?)\\s+{$number}\\s+{$number}\\s*\\)$/", $value, $parts) === 1) {
            $lightness = $parts[2] === '%' ? (float) $parts[1] / 100 : (float) $parts[1];

            return new self(min(1.0, max(0.0, $lightness)), max(0.0, (float) $parts[3]), (float) $parts[4]);
        }

        throw new InvalidArgumentException("Not an opaque hex or oklch() colour: {$css}");
    }

    public function hex(): string
    {
        $channels = array_map(function (float $channel): int {
            $channel = min(1.0, max(0.0, $channel));
            $encoded = $channel <= 0.0031308 ? 12.92 * $channel : 1.055 * $channel ** (1 / 2.4) - 0.055;

            return (int) round($encoded * 255);
        }, $this->linearChannels());

        return sprintf('#%02x%02x%02x', ...$channels);
    }

    /** `oklch(L C H)` inside sRGB, rounded. */
    public function css(): string
    {
        // Five decimals keep every 8-bit colour on its own step.
        $lightness = round($this->lightness, 5);
        $chroma = $this->chroma;

        if (! (new self($lightness, $chroma, $this->hue))->fitsSrgb()) {
            [$low, $high] = [0.0, $chroma];

            for ($i = 0; $i < 24; $i++) {
                $middle = ($low + $high) / 2;
                (new self($lightness, $middle, $this->hue))->fitsSrgb() ? $low = $middle : $high = $middle;
            }

            $chroma = $low;
        }

        $chroma = round($chroma, 5);
        $hue = $chroma === 0.0 ? 0.0 : fmod(fmod($this->hue, 360) + 360, 360);

        return sprintf('oklch(%s %s %s)', self::number($lightness, 5), self::number($chroma, 5), self::number($hue, 3));
    }

    /** Relative luminance (WCAG). */
    public function luminance(): float
    {
        [$red, $green, $blue] = array_map(
            fn (float $channel): float => min(1.0, max(0.0, $channel)),
            $this->linearChannels(),
        );

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /** WCAG contrast ratio, from 1 to 21. */
    public function contrast(self $other): float
    {
        $luminances = [$this->luminance(), $other->luminance()];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    /** Mixes in OKLab; `$share` of the other colour, from 0 to 1. */
    public function mix(self $other, float $share): self
    {
        $from = $this->oklab();
        $to = $other->oklab();
        [$lightness, $a, $b] = array_map(
            fn (float $start, float $end): float => $start + ($end - $start) * $share,
            $from,
            $to,
        );

        return self::fromOklab($lightness, $a, $b);
    }

    /**
     * The smallest change of lightness towards that of `$target` that gives
     * `$minimum` contrast with `$against`, both as css() writes the result
     * and as the browser paints it in 8 bits per channel. When no
     * lightness on the way reaches the minimum, the one with the highest
     * contrast is returned: the caller checks the result if it matters.
     */
    public function towards(self $target, self $against, float $minimum): self
    {
        $best = $this;
        $bestRatio = 0.0;
        $paintedAgainst = self::parse($against->hex());

        for ($step = 0; $step <= self::STEPS; $step++) {
            $lightness = $this->lightness + ($target->lightness - $this->lightness) * $step / self::STEPS;
            $candidate = self::parse((new self($lightness, $this->chroma, $this->hue))->css());
            $ratio = min(
                $candidate->contrast($against),
                self::parse($candidate->hex())->contrast($paintedAgainst),
            );

            if ($ratio >= $minimum) {
                return $candidate;
            }

            if ($ratio > $bestRatio) {
                [$best, $bestRatio] = [$candidate, $ratio];
            }
        }

        return $best;
    }

    /** A plain decimal: PHP would write small floats with an exponent. */
    private static function number(float $value, int $decimals): string
    {
        $number = number_format($value, $decimals, '.', '');

        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private function fitsSrgb(): bool
    {
        foreach ($this->linearChannels() as $channel) {
            if ($channel < -self::TOLERANCE || $channel > 1 + self::TOLERANCE) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{float, float, float}
     */
    private function oklab(): array
    {
        return [$this->lightness, $this->chroma * cos(deg2rad($this->hue)), $this->chroma * sin(deg2rad($this->hue))];
    }

    /**
     * Linear sRGB, not clipped.
     *
     * @return array{float, float, float}
     */
    private function linearChannels(): array
    {
        [$lightness, $a, $b] = $this->oklab();

        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    private static function fromOklab(float $lightness, float $a, float $b): self
    {
        $hue = fmod(rad2deg(atan2($b, $a)) + 360, 360);

        return new self($lightness, hypot($a, $b), $hue);
    }

    private static function fromLinear(float $red, float $green, float $blue): self
    {
        $l = (0.4122214708 * $red + 0.5363325363 * $green + 0.0514459929 * $blue) ** (1 / 3);
        $m = (0.2119034982 * $red + 0.6806995451 * $green + 0.1073969566 * $blue) ** (1 / 3);
        $s = (0.0883024619 * $red + 0.2817188376 * $green + 0.6299787005 * $blue) ** (1 / 3);

        return self::fromOklab(
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        );
    }

    private static function linear(float $channel): float
    {
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }
}
