<?php

namespace App\Http\Resources\Api;

use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tag
 */
class TagResource extends JsonResource
{
    /**
     * @return array{slug: string, name: array<string, string>}
     */
    public function toArray(Request $request): array
    {
        return ['slug' => $this->slug, 'name' => $this->name];
    }
}
