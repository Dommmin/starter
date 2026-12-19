<?php

namespace App\Http\Requests\Admin\Newsletter;

use App\Enums\NewsletterStatus;
use App\Support\Listing\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

class ListSubscribersRequest extends FormRequest
{
    /** The route checks the policy; this request only validates the list input. */
    public function authorize(): bool
    {
        return true;
    }

    public function listQuery(): ListQuery
    {
        return ListQuery::make()
            ->searchable('email')
            ->sortable(['email', 'status', 'created_at'], default: 'created_at', defaultDirection: 'desc')
            ->filter('status', ['all', 'active', 'pending', 'unsubscribed', 'bounced', 'complained'], default: 'all', apply: function (Builder $query, string $value): void {
                $status = NewsletterStatus::tryFrom($value);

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
