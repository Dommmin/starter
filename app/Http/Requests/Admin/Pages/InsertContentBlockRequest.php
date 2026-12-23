<?php

namespace App\Http\Requests\Admin\Pages;

use App\Models\ContentBlock;
use App\Models\Page;
use Illuminate\Foundation\Http\FormRequest;

class InsertContentBlockRequest extends FormRequest
{
    /**
     * The route checks `update`; the block appears in its own language, so
     * a page published in that language also needs `publish`.
     */
    public function authorize(): bool
    {
        $page = $this->route('page');
        $id = $this->input('content_block_id');
        $block = is_numeric($id) ? ContentBlock::query()->find((int) $id) : null;

        return $page instanceof Page
            && ($this->user()?->can('updateContent', [$page, $block?->locale]) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['content_block_id' => ['required', 'integer', 'exists:content_blocks,id']];
    }
}
