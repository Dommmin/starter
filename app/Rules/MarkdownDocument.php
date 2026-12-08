<?php

namespace App\Rules;

use App\Repositories\Media\MediaAssetRepository;
use App\Services\Content\MarkdownText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Accept only markdown bodies whose images are DAM references. Links are
 * not checked here: the public renderer sanitises them, so the stored text
 * never decides what a visitor gets.
 *
 * Without the media repository (`null`, e.g. isolated unit use) no image
 * reference can be verified, so every image is rejected.
 */
class MarkdownDocument implements ValidationRule
{
    /** Maximum size of the markdown body in bytes. */
    public const int MAX_BYTES = 200_000;

    /** Maximum number of images in one body. */
    public const int MAX_IMAGES = 100;

    public function __construct(
        private readonly MarkdownText $markdown,
        private readonly ?MediaAssetRepository $media = null,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $violations = $this->violations($value);

        if ($violations === []) {
            return;
        }

        $fail(match ($violations[0]) {
            'too_large' => __('admin.pages.validation.bodyTooLarge'),
            'invalid_image' => __('admin.richText.imageInvalid'),
            default => __('admin.pages.validation.bodyInvalid'),
        });
    }

    /**
     * Describe why the value is not an acceptable markdown body. An empty
     * list means the body may be stored.
     *
     * @return list<string> Machine-readable violation codes.
     */
    public function violations(mixed $value): array
    {
        if (! is_string($value)) {
            return ['not_a_document'];
        }

        if (strlen($value) > self::MAX_BYTES) {
            return ['too_large'];
        }

        $urls = $this->markdown->imageUrls($value);

        if ($urls === []) {
            return [];
        }

        foreach ($urls as $url) {
            if (preg_match('/^media:\d+$/', $url) !== 1) {
                return ['invalid_image'];
            }
        }

        $ids = array_values(array_unique($this->markdown->mediaIds($value)));

        if ($ids === [] || count($ids) > self::MAX_IMAGES || $this->media === null) {
            return ['invalid_image'];
        }

        $usable = $this->media->usableImagesByIds($ids);

        foreach ($ids as $id) {
            if (! $usable->has($id)) {
                return ['invalid_image'];
            }
        }

        return [];
    }
}
