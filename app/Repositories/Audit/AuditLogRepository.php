<?php

namespace App\Repositories\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Named read queries of the audit log.
 */
class AuditLogRepository
{
    /**
     * Base query of the admin audit list with the actor's display name.
     *
     * @return Builder<AuditLog>
     */
    public function adminListQuery(): Builder
    {
        return AuditLog::query()->with('actor:id,name');
    }

    /**
     * The newest audit entries with the actor's display name.
     *
     * @return Collection<int, AuditLog>
     */
    public function latest(int $limit): Collection
    {
        return $this->adminListQuery()
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The newest audit entries of one record with the actor's display name.
     *
     * @return Collection<int, AuditLog>
     */
    public function forSubject(Model $subject, int $limit): Collection
    {
        return $this->adminListQuery()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The users that appear in the audit log, by name: the options of the
     * actor filter.
     *
     * @return Collection<int, User>
     */
    public function actors(): Collection
    {
        return User::query()
            ->whereIn('id', AuditLog::query()->whereNotNull('actor_id')->distinct()->select('actor_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
