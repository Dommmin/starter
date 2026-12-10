<?php

namespace App\Http\Requests\Admin\Comments;

use App\Enums\CommentStatus;
use App\Support\Listing\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

class ListCommentsRequest extends FormRequest
{
    /**
     * The route checks `viewAny`; this request only validates the list input.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function listQuery(): ListQuery
    {
        return ListQuery::make()
            ->searchable('body')
            ->sortable(['status', 'created_at'], default: 'created_at', defaultDirection: 'desc')
            ->filter('status', ['pending', 'approved', 'hidden', 'all'], default: 'pending', apply: function (Builder $query, string $value): void {
                $status = CommentStatus::tryFrom($value);

                if ($status !== null) {
                    $query->where('status', $status);
                }
            })
            ->perPage(20);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->listQuery()->rules();
    }
}
