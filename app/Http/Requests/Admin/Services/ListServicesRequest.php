<?php

namespace App\Http\Requests\Admin\Services;

use App\Support\Listing\ListQuery;
use Illuminate\Foundation\Http\FormRequest;

class ListServicesRequest extends FormRequest
{
    /**
     * Authorization is enforced on the route (`can:viewAny,App\Models\Service`);
     * this request only validates input.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Single source of the list contract: search columns, sort and filter
     * allowlists, and page size.
     */
    public function listQuery(): ListQuery
    {
        return ListQuery::make()
            ->sortable(['name', 'published', 'created_at'], default: 'created_at', defaultDirection: 'desc')
            ->perPage(15);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->listQuery()->rules();
    }
}
