<?php

namespace App\Themes;

use InvalidArgumentException;

/**
 * Checks a theme before it can be printed. Token values go into a <style>
 * element unescaped, so this is the security boundary: nothing that could
 * close the block or the element, or load a remote resource, passes.
 */
class ThemeValidator
{
    public const string UNSAFE_VALUE = '/[{};<>`\\\\\x00-\x1F\x7F]|url\(|@import|expression\(|javascript:/i';

    /**
     * @throws InvalidArgumentException
     */
    public function validate(Theme $theme): void
    {
        $fail = fn (string $reason) => throw new InvalidArgumentException(sprintf('Theme %s: %s.', $theme::class, $reason));

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $theme->slug()) !== 1) {
            $fail('invalid slug');
        }

        if ($theme->effect() !== null && ! in_array($theme->effect(), Theme::EFFECTS, true)) {
            $fail('unknown effect');
        }

        foreach ($theme->tokens() as $mode => $values) {
            foreach ($values as $name => $value) {
                if (! in_array($name, Theme::TOKENS, true)) {
                    $fail("unknown token {$name}");
                }

                if ($value === '' || strlen($value) > 200 || preg_match(self::UNSAFE_VALUE, $value) === 1) {
                    $fail("unsafe value of {$name} ({$mode})");
                }
            }
        }
    }
}
