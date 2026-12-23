<?php

namespace App\Http\Requests\Admin\Themes;

use App\Models\CustomTheme;
use App\Themes\Stored\ThemeDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Unsaved changes of a stored theme (`theme_id`) or of a new copy (`source`).
 * The name is optional: colours can be tried before the theme has one. A draft
 * kept for the site also names the `version` its form was loaded with, so that
 * saving it later cannot overwrite someone else's change.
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
            'version' => ['nullable', Rule::requiredIf($this->routeIs('admin.themes.draft.store') && $this->filled('theme_id')), 'string', 'max:64'],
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
            version: $id === null ? null : $this->validated('version'),
            advanced: $this->advanced(),
        );
    }
}
