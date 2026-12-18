<?php

namespace App\Actions\ArticleCtas;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\ArticleCta;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create, change or delete a call to action box in one transaction with an
 * audit entry. At most one enabled box is the default.
 */
class SaveArticleCta
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @param  array{content: array<string, array<string, string>>, is_default: bool, enabled: bool, sort_order: int, lead_magnet_id: int|null}  $attributes
     * @param  list<int>  $tagIds
     *
     * @throws ValidationException When the box changed in the meantime (`conflict`).
     */
    public function handle(?ArticleCta $cta, array $attributes, array $tagIds, User $actor, ?string $expectedUpdatedAt = null): ArticleCta
    {
        return DB::transaction(function () use ($cta, $attributes, $tagIds, $actor, $expectedUpdatedAt): ArticleCta {
            $isNew = $cta === null;

            if ($cta !== null) {
                $cta = ArticleCta::query()->whereKey($cta->id)->lockForUpdate()->firstOrFail();
                $expected = $expectedUpdatedAt === null ? null : Carbon::parse($expectedUpdatedAt)->getTimestamp();

                if ($cta->updated_at?->getTimestamp() !== $expected) {
                    throw ValidationException::withMessages(['conflict' => __('admin.articleCtas.conflict')]);
                }
            }

            $cta ??= new ArticleCta;
            /** @var list<int> $tagsBefore */
            $tagsBefore = $isNew ? [] : $cta->tags()->pluck('tags.id')->all();

            $cta->fill($attributes);

            $changes = [];
            foreach (array_keys($attributes) as $field) {
                if ($isNew || $cta->isDirty($field)) {
                    $changes[$field] = RecordAuditEvent::change($isNew ? null : $cta->getOriginal($field), $cta->getAttribute($field));
                }
            }

            // Always bumps updated_at, so every save is a new version.
            $cta->touch();

            if (array_diff($tagsBefore, $tagIds) !== [] || array_diff($tagIds, $tagsBefore) !== []) {
                $changes['tags'] = RecordAuditEvent::change(Tag::slugsOf($tagsBefore), Tag::slugsOf($tagIds));
                $cta->tags()->sync($tagIds);
            }

            // A switched off box is not what readers get, so it takes nothing over.
            if ($cta->is_default && $cta->enabled) {
                ArticleCta::query()->whereKeyNot($cta->id)->where('is_default', true)->update(['is_default' => false]);
            }

            $this->audit->handle($isNew ? AuditAction::ArticleCtaCreated : AuditAction::ArticleCtaUpdated, $cta, $actor, $changes);

            return $cta;
        });
    }

    public function delete(ArticleCta $cta, User $actor): void
    {
        DB::transaction(function () use ($cta, $actor): void {
            $this->audit->handle(AuditAction::ArticleCtaDeleted, $cta, $actor, [
                'content' => RecordAuditEvent::change($cta->content, null),
            ]);

            $cta->delete();
        });
    }
}
