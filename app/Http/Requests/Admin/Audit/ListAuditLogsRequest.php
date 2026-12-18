<?php

namespace App\Http\Requests\Admin\Audit;

use App\Enums\AuditAction;
use App\Support\Audit\AuditSubjectLinks;
use App\Support\Listing\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

class ListAuditLogsRequest extends FormRequest
{
    /**
     * Authorization is enforced on the route (`can:viewAny,App\Models\AuditLog`);
     * this request only validates input.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The list sends `all` for a record, actor or date filter that is not
     * set; it means the same as an absent parameter.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(collect(['subject_type', 'subject_id', 'actor', 'from', 'to'])
            ->filter(fn (string $key): bool => $this->input($key) === 'all')
            ->mapWithKeys(fn (string $key): array => [$key => null])
            ->all());
    }

    /**
     * Single source of the audit list contract: action and record type
     * filters, date sort (newest first) and page size.
     */
    public function listQuery(): ListQuery
    {
        return ListQuery::make()
            ->sortable(['created_at'], default: 'created_at', defaultDirection: 'desc')
            ->filter('action', ['all', ...AuditAction::values()], default: 'all', apply: function (Builder $query, string $value): void {
                if ($value !== 'all') {
                    $query->where('action', $value);
                }
            })
            ->filter('subject_type', ['all', ...AuditSubjectLinks::types()], default: 'all', apply: function (Builder $query, string $value): void {
                if ($value !== 'all') {
                    $query->where('subject_type', AuditSubjectLinks::morphClass($value));
                }
            })
            ->perPage(25);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = $this->listQuery()->rules();

        return [
            ...$rules,
            // An id alone would match a record of another type.
            'subject_type' => [...($rules['subject_type'] ?? []), 'required_with:subject_id'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'actor' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }

    /**
     * Narrow the list to one record, one actor and an inclusive date range of
     * `created_at`; the record type filter lives in {@see self::listQuery()}.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $validated
     * @return Builder<TModel>
     */
    public function applyRecordFilters(Builder $query, array $validated): Builder
    {
        if (isset($validated['subject_id'])) {
            $query->where($query->qualifyColumn('subject_id'), (int) $validated['subject_id']);
        }

        if (isset($validated['actor'])) {
            $query->where($query->qualifyColumn('actor_id'), (int) $validated['actor']);
        }

        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            $date = $validated[$key] ?? null;

            if (is_string($date) && $date !== '') {
                $query->whereDate($query->qualifyColumn('created_at'), $operator, $date);
            }
        }

        return $query;
    }

    /**
     * The effective record, actor and date filters echoed back to the list;
     * `all` when a filter is not set.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    public function recordFilters(array $validated): array
    {
        return [
            'subject_id' => isset($validated['subject_id']) ? (string) (int) $validated['subject_id'] : 'all',
            'actor' => isset($validated['actor']) ? (string) (int) $validated['actor'] : 'all',
            'from' => is_string($validated['from'] ?? null) ? $validated['from'] : 'all',
            'to' => is_string($validated['to'] ?? null) ? $validated['to'] : 'all',
        ];
    }
}
