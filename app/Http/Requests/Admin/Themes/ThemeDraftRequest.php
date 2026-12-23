<?php

namespace App\Http\Requests\Admin\Themes;

use App\Models\CustomTheme;
use App\Themes\Stored\ThemeDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Unsaved changes of a stored theme (`theme_id`) or of a new copy (`source`).
 * The name is optional: colours can be tried before the theme has one.
 */
class ThemeDraftRequest extends FormRequest
{
    use ValidatesThemeSettings;

    public function authorize(): bool
    {
        $id = $this->input('theme_id');
        $theme = is_numeric($id) ? CustomTheme::query()->find((int) $id) : null;

        return $theme === null
            ? ($this->user()?->can('create', CustomTheme::class) ?? false)
            : ($this->user()?->can('update', $theme) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'theme_id' => ['nullable', 'bail', 'required_without:source', 'prohibits:source', 'integer', Rule::exists(CustomTheme::class, 'id')],
            'source' => ['nullable', 'bail', 'required_without:theme_id', ...$this->sourceRules()],
            'name' => ['nullable', ...$this->nameRules()],
            ...$this->themeRules(),
        ];
    }

    public function draft(): ThemeDraft
    {
        $id = $this->validated('theme_id');
        $source = $this->validated('source');
        $name = $this->validated('name');

        return new ThemeDraft(
            themeId: $id === null ? null : (int) $id,
            source: $source === null ? null : (string) $source,
            name: $name === null ? null : (string) $name,
            settings: $this->settings(),
        );
    }
}
