<?php

namespace App\Actions\ArticleSeries;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\ArticleSeries;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create, rename or delete a series in one transaction with an audit entry.
 * Deleting a series keeps its articles.
 */
class SaveArticleSeries
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @param  array<string, string>  $name
     *
     * @throws ValidationException When the series changed in the meantime (`conflict`).
     */
    public function handle(?ArticleSeries $series, array $name, User $actor, ?string $expectedUpdatedAt = null): ArticleSeries
    {
        return DB::transaction(function () use ($series, $name, $actor, $expectedUpdatedAt): ArticleSeries {
            $isNew = $series === null;

            if ($series !== null) {
                $series = ArticleSeries::query()->whereKey($series->id)->lockForUpdate()->firstOrFail();
                $expected = $expectedUpdatedAt === null ? null : Carbon::parse($expectedUpdatedAt)->getTimestamp();

                if ($series->updated_at?->getTimestamp() !== $expected) {
                    throw ValidationException::withMessages(['conflict' => __('admin.articleSeries.conflict')]);
                }
            }

            $series ??= new ArticleSeries;
            $previous = $isNew ? null : $series->name;

            $series->fill(['name' => $name]);
            // Always bumps updated_at, so every save is a new version.
            $series->touch();

            $this->audit->handle($isNew ? AuditAction::ArticleSeriesCreated : AuditAction::ArticleSeriesUpdated, $series, $actor, [
                'name' => RecordAuditEvent::change($previous, $series->name),
            ]);

            return $series;
        });
    }

    public function delete(ArticleSeries $series, User $actor): void
    {
        DB::transaction(function () use ($series, $actor): void {
            $this->audit->handle(AuditAction::ArticleSeriesDeleted, $series, $actor, [
                'name' => RecordAuditEvent::change($series->name, null),
            ]);

            // The part number means nothing without its series. A base query
            // leaves `updated_at`, so open article forms do not turn stale.
            $series->articles()->withTrashed()->toBase()->update(['series_id' => null, 'series_part' => null]);
            $series->delete();
        });
    }
}
