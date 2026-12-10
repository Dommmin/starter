<?php

namespace App\Actions\Content;

use App\Models\Project;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Store the manual order of all services or all projects. The editor sends
 * every id; a list that no longer matches the stored records is rejected.
 * `updated_at` is left alone, so reordering never causes an edit conflict.
 */
class ReorderCatalog
{
    /**
     * @param  class-string<Service|Project>  $model
     * @param  list<int>  $ids  All record ids in the new order.
     *
     * @throws ValidationException When records were added or removed in the meantime (`conflict`).
     */
    public function handle(string $model, array $ids): void
    {
        DB::transaction(function () use ($model, $ids): void {
            $stored = $model::query()->lockForUpdate()->pluck('id')->all();

            if (count($stored) !== count($ids) || array_diff($stored, $ids) !== []) {
                throw ValidationException::withMessages(['conflict' => __('admin.catalogOrder.conflict')]);
            }

            foreach ($ids as $index => $id) {
                $model::query()->whereKey($id)->toBase()->update(['position' => $index + 1]);
            }
        });
    }
}
