<?php

namespace App\Themes;

/**
 * Checks the custom CSS of a theme, which is printed unescaped in a <style>
 * element: it can neither close the element nor load anything from elsewhere.
 * Without `<` and backslashes there is no other spelling of a refused word.
 *
 * Stored CSS is checked again on every read, and one refused rule switches the
 * whole theme off. So before making this stricter, look at what the installed
 * sites have stored.
 */
class CustomCssValidator
{
    public const int MAX_CHARACTERS = 50_000;

    /** What a MySQL `text` column holds. */
    public const int MAX_BYTES = 65_535;

    private const array FORBIDDEN = ['<', '\\', '@import', 'url(', 'image-set(', 'src(', 'expression(', 'javascript:'];

    /**
     * @return string|null Translation key of the reason; null when the CSS may be used.
     */
    public function error(string $css): ?string
    {
        return match (true) {
            strlen($css) > self::MAX_BYTES && mb_strlen($css) <= self::MAX_CHARACTERS => 'admin.themes.css.tooManyBytes',
            mb_strlen($css) > self::MAX_CHARACTERS => 'admin.themes.css.tooLong',
            ! mb_check_encoding($css, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0E-\x1F\x7F]/', $css) === 1 => 'admin.themes.css.characters',
            $this->isForbidden($css) => 'admin.themes.css.forbidden',
            default => null,
        };
    }

    private function isForbidden(string $css): bool
    {
        foreach (self::FORBIDDEN as $fragment) {
            if (stripos($css, $fragment) !== false) {
                return true;
            }
        }

        return false;
    }
}
