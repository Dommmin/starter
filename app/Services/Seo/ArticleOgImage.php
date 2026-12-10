<?php

namespace App\Services\Seo;

use App\Data\Media\MediaImageData;
use App\Models\ArticleTranslation;
use App\Repositories\Settings\SiteSettingsRepository;
use GdImage;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use RuntimeException;

/**
 * The sharing image (1200×630: site name and title) of a published article
 * without a cover. Files live on the public disk and are named after what is
 * drawn on them, so a changed title gets a new address and crawlers cannot
 * keep an old picture. Needs GD with FreeType; without it nothing is made and
 * the site's default sharing image stays.
 */
class ArticleOgImage
{
    use Localizable;

    private const string DIRECTORY = 'og/articles';

    /** Raise after changing the look, so existing files are drawn again. */
    private const int VERSION = 1;

    private const int WIDTH = 1200;

    private const int HEIGHT = 630;

    private const int MARGIN = 90;

    private const int TITLE_SIZE = 52;

    private const int LINE_HEIGHT = 88;

    private const int MAX_LINES = 4;

    public function __construct(private readonly SiteSettingsRepository $settings) {}

    public function isSupported(): bool
    {
        return (bool) config('seo.og_images') && function_exists('imagettftext');
    }

    /**
     * Address of the ready image, or null when there is none (yet).
     */
    public function url(ArticleTranslation $translation): ?string
    {
        if (! $this->isWanted($translation)) {
            return null;
        }

        $path = $this->path($translation);

        return $this->disk()->exists($path) ? $this->disk()->url($path) : null;
    }

    /**
     * The same image as a picture for article cards, when it is ready.
     */
    public function picture(ArticleTranslation $translation): ?MediaImageData
    {
        $url = $this->url($translation);

        return $url === null ? null : new MediaImageData(
            sources: [],
            src: $url,
            srcset: $url.' '.self::WIDTH.'w',
            width: self::WIDTH,
            height: self::HEIGHT,
        );
    }

    /**
     * Bring the stored file in line with the translation: draw the missing
     * one, or remove what is no longer wanted. Safe to repeat.
     */
    public function sync(ArticleTranslation $translation, bool $force = false): void
    {
        if (! $this->isWanted($translation)) {
            $this->forget($translation->id);

            return;
        }

        $path = $this->path($translation);

        if (! $this->isSupported() || (! $force && $this->disk()->exists($path))) {
            return;
        }

        if (! $this->disk()->put($path, $this->render($translation->title, $this->siteName($translation)))) {
            throw new RuntimeException("Unable to write the sharing image: {$path}");
        }

        $this->forget($translation->id, except: $path);
    }

    public function forget(int $translationId, ?string $except = null): void
    {
        $old = array_filter(
            $this->disk()->files(self::DIRECTORY),
            static fn (string $file): bool => $file !== $except && str_starts_with(basename($file), "{$translationId}-"),
        );

        $this->disk()->delete(array_values($old));
    }

    private function isWanted(ArticleTranslation $translation): bool
    {
        // Neither a draft's nor a scheduled article's title may appear in a
        // public file before the article is visible; a chosen cover wins.
        return $translation->isVisible() && $translation->article->cover_media_id === null;
    }

    private function path(ArticleTranslation $translation): string
    {
        $content = self::VERSION."\n".$this->siteName($translation)."\n".$translation->title;

        return self::DIRECTORY."/{$translation->id}-".substr(hash('sha256', $content), 0, 16).'.png';
    }

    private function siteName(ArticleTranslation $translation): string
    {
        // The fallback name is translated; a worker and a request must agree.
        return $this->withLocale($translation->locale, fn (): string => $this->settings->siteName());
    }

    private function disk(): Cloud
    {
        return Storage::disk((string) config('media.public_disk'));
    }

    private function render(string $title, string $siteName): string
    {
        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);

        imagefilledrectangle($image, 0, 0, self::WIDTH, self::HEIGHT, $this->color($image, 250, 250, 249));
        imagefilledrectangle($image, 0, 0, self::WIDTH, 16, $this->color($image, 15, 118, 110));

        $width = self::WIDTH - 2 * self::MARGIN;
        $regular = resource_path('fonts/og/InstrumentSans-Regular.ttf');
        $bold = resource_path('fonts/og/InstrumentSans-Bold.ttf');

        $this->write($image, 26, 128, $this->color($image, 82, 82, 91), $regular, $this->wrap($siteName, $regular, 26, $width, 1)[0] ?? '');

        $ink = $this->color($image, 24, 24, 27);

        foreach ($this->wrap($title, $bold, self::TITLE_SIZE, $width, self::MAX_LINES) as $index => $line) {
            $this->write($image, self::TITLE_SIZE, 260 + $index * self::LINE_HEIGHT, $ink, $bold, $line);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * @param  int<0, 255>  $red
     * @param  int<0, 255>  $green
     * @param  int<0, 255>  $blue
     */
    private function color(GdImage $image, int $red, int $green, int $blue): int
    {
        return (int) imagecolorallocate($image, $red, $green, $blue);
    }

    private function write(GdImage $image, int $size, int $baseline, int $color, string $font, string $text): void
    {
        // GD reads `&#…;` as a character code; keep the text as written.
        imagettftext($image, $size, 0, self::MARGIN, $baseline, $color, $font, str_replace('&', '&#38;', $text));
    }

    /**
     * Break the text into at most `$maxLines` lines that fit the width,
     * ending with an ellipsis when something had to be left out.
     *
     * @return list<string>
     */
    private function wrap(string $text, string $font, int $size, int $width, int $maxLines): array
    {
        // The font has no emoji; they would show as empty boxes.
        $text = (string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $text);
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $fits = function (string $line) use ($font, $size, $width): bool {
            $box = imagettfbbox($size, 0, $font, str_replace('&', '&#38;', $line));

            return $box !== false && $width >= $box[2] - $box[0];
        };

        $lines = [];
        $line = '';

        foreach ($words as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";

            if ($fits($candidate)) {
                $line = $candidate;

                continue;
            }

            if ($line !== '') {
                $lines[] = $line;
            }

            // A single word wider than the card is cut into pieces.
            while (! $fits($word) && mb_strlen($word) > 1) {
                $length = mb_strlen($word) - 1;

                while ($length > 1 && ! $fits(mb_substr($word, 0, $length))) {
                    $length--;
                }

                $lines[] = mb_substr($word, 0, $length);
                $word = mb_substr($word, $length);
            }

            $line = $word;
        }

        if ($line !== '') {
            $lines[] = $line;
        }

        if (count($lines) <= $maxLines) {
            return $lines;
        }

        $lines = array_slice($lines, 0, $maxLines);
        $last = $lines[$maxLines - 1];

        while (mb_strlen($last) > 1 && ! $fits("{$last}…")) {
            $last = mb_substr($last, 0, -1);
        }

        $lines[$maxLines - 1] = mb_rtrim($last, ' .,;:').'…';

        return array_values($lines);
    }
}
