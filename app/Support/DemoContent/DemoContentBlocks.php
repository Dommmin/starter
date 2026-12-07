<?php

namespace App\Support\DemoContent;

use App\Actions\Content\ContentBlocks;
use App\Contracts\DemoContent\DemoContentProvider;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\DemoContent;
use Database\Seeders\FeatureShowcaseSeeder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Shared blocks of {@see FeatureShowcaseSeeder}. A block counts as edited
 * when it changed, or when any page other than an unedited sample page uses
 * it. Runs after {@see DemoPages}, so by then its own pages are gone.
 */
class DemoContentBlocks implements DemoContentProvider
{
    use MatchesSeededTranslations;

    public function __construct(private readonly ContentBlocks $blocks) {}

    public function label(): string
    {
        return 'content blocks';
    }

    public function resetsInsteadOfDeleting(): bool
    {
        return false;
    }

    public function records(): array
    {
        return array_values(ContentBlock::query()
            ->whereIn('name', array_column(FeatureShowcaseSeeder::BLOCKS, 'name'))
            ->orderBy('id')
            ->get()
            ->all());
    }

    public function isModifiedSinceSeed(Model $record): bool
    {
        $block = $this->block($record);

        if ($block->updated_at?->gt($block->created_at) === true) {
            return true;
        }

        $pageIds = $block->sections()->pluck('page_id')->unique();

        if ($pageIds->isEmpty()) {
            return false;
        }

        $removable = collect($this->matchingRecords(Page::query(), DemoContent::PAGES))
            ->reject(fn (Model $page): bool => $page instanceof Page && $this->wasModified($page))
            ->map(fn (Model $page): mixed => $page->getKey());

        return $pageIds->diff($removable)->isNotEmpty();
    }

    public function describe(Model $record): string
    {
        return $this->block($record)->name;
    }

    public function delete(Model $record, User $actor): void
    {
        $this->blocks->delete($this->block($record), $actor);
    }

    private function block(Model $record): ContentBlock
    {
        if (! $record instanceof ContentBlock) {
            throw new InvalidArgumentException('Expected a content block.');
        }

        return $record;
    }
}
