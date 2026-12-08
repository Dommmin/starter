<?php

namespace App\Repositories\Reactions;

use App\Enums\ReactionTarget;
use App\Models\Reaction;
use App\Models\User;

class ReactionRepository
{
    /**
     * Totals and the viewer's vote for many targets of one kind, in at most
     * two queries.
     *
     * @param  list<int>  $ids
     * @return array<int, array{likes: int, dislikes: int, mine: int}>
     */
    public function summaries(ReactionTarget $target, array $ids, ?User $viewer): array
    {
        if ($ids === []) {
            return [];
        }

        $votes = Reaction::query()->where('reactable_type', $target)->whereIn('reactable_id', $ids);

        $totals = [];
        $rows = (clone $votes)
            ->toBase()
            ->select('reactable_id', 'value')
            ->selectRaw('count(*) as total')
            ->groupBy('reactable_id', 'value')
            ->get();

        foreach ($rows as $row) {
            $totals[(int) $row->reactable_id][(int) $row->value] = (int) $row->total;
        }

        $own = $viewer === null
            ? []
            : $votes->where('user_id', $viewer->id)->pluck('value', 'reactable_id')->all();

        $summaries = [];
        foreach ($ids as $id) {
            $summaries[$id] = [
                'likes' => $totals[$id][1] ?? 0,
                'dislikes' => $totals[$id][-1] ?? 0,
                'mine' => (int) ($own[$id] ?? 0),
            ];
        }

        return $summaries;
    }

    /**
     * @param  list<int>  $ids
     */
    public function forget(ReactionTarget $target, array $ids): void
    {
        Reaction::query()->where('reactable_type', $target)->whereIn('reactable_id', $ids)->delete();
    }
}
