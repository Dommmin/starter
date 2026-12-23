<?php

namespace App\Http\Requests\Admin\Themes;

use App\Models\CustomTheme;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The theme form. A new theme names the one it copies (`source`), a change the
 * `version` it was loaded with. Contrast is checked by SaveCustomTheme on the
 * whole result; with `themes.advanced` the request can accept a poor one.
 */
class SaveCustomThemeRequest extends FormRequest
{
    use ValidatesThemeSettings;

    public function authorize(): bool
    {
        $theme = $this->route('customTheme');

        return $theme instanceof CustomTheme
            ? ($this->user()?->can('update', $theme) ?? false)
            : ($this->user()?->can('create', CustomTheme::class) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', ...$this->nameRules()],
            ...$this->themeRules(),
            ...($this->isAdvanced() ? ['accept_contrast' => ['nullable', 'boolean']] : []),
            ...($this->route('customTheme') === null
                ? ['source' => ['required', ...$this->sourceRules()]]
                : ['version' => ['required', 'string']]),
        ];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    public function source(): string
    {
        return $this->string('source')->toString();
    }

    public function acceptsContrast(): bool
    {
        return (bool) $this->validated('accept_contrast');
    }

    public function expectedVersion(): string
    {
        return $this->string('version')->toString();
    }
}
