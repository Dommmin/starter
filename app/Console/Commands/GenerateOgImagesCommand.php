<?php

namespace App\Console\Commands;

use App\Models\ArticleTranslation;
use App\Services\Seo\ArticleOgImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('og:generate {--force : Draw existing images again}')]
#[Description('Draw the missing sharing images of published articles without a cover')]
class GenerateOgImagesCommand extends Command
{
    public function handle(ArticleOgImage $images): int
    {
        if (! $images->isSupported()) {
            $this->warn('Sharing images are off (SEO_OG_IMAGES) or PHP GD has no FreeType support.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');

        ArticleTranslation::query()->with('article')->chunkById(100, function ($translations) use ($images, $force): void {
            foreach ($translations as $translation) {
                $images->sync($translation, $force);
            }
        });

        $this->info('Sharing images are up to date.');

        return self::SUCCESS;
    }
}
