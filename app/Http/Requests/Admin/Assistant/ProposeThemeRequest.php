<?php

namespace App\Http\Requests\Admin\Assistant;

use App\Enums\AssistantFeature;
use App\Models\CustomTheme;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Description of the site a theme is proposed for. 404 while the feature is
 * unavailable; only users who may create themes may ask.
 */
class ProposeThemeRequest extends FormRequest
{
    public const int DESCRIPTION_MAX = 500;

    public function authorize(): bool
    {
        abort_unless(AssistantFeature::Theme->isAvailable(), 404);

        return $this->user()?->can('create', CustomTheme::class) === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:'.self::DESCRIPTION_MAX],
        ];
    }

    public function description(): string
    {
        return $this->string('description')->trim()->toString();
    }
}
