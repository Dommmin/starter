<?php

namespace App\Actions\Content;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Make the stored translations of a service or project equal to the given
 * set: rows for the listed languages are created or updated, rows for
 * languages not listed are removed. Call it inside the caller's transaction.
 */
class SyncTranslations
{
    /**
     * @param  HasMany<*, *>  $relation  The record's `translations` relation.
     * @param  array<string, array<string, mixed>>  $translations  Field values by language code.
     */
    public function handle(HasMany $relation, array $translations): void
    {
        // A clone: filtering the relation itself would leak into the lookups below.
        (clone $relation)->whereNotIn('locale', array_keys($translations))->delete();

        foreach ($translations as $locale => $values) {
            $relation->updateOrCreate(['locale' => $locale], $values);
        }
    }
}
