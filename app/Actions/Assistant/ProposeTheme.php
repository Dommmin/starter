<?php

namespace App\Actions\Assistant;

use App\Actions\Assistant\Exceptions\AssistantBudgetExceeded;
use App\Actions\Assistant\Exceptions\AssistantUnavailable;
use App\Ai\Agents\ThemeProposalAgent;
use App\Enums\AssistantFeature;
use App\Models\CustomTheme;
use App\Models\User;
use App\Themes\Color;
use App\Themes\Stored\StoredTheme;
use App\Themes\Stored\ThemeDraft;
use App\Themes\Stored\ThemeDrafts;
use App\Themes\Stored\ThemeSettingRules;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Turn a description of a site into the draft of a new theme. Nothing is
 * saved: a person opens the draft in the theme editor, where contrast and the
 * right to save are checked as for any other theme.
 *
 * Only the simple settings are taken from the answer, and only a theme of the
 * code can be the base: a copy of a stored one would bring its overrides and
 * custom CSS along.
 */
class ProposeTheme
{
    /** WCAG AA for text, as in ThemeContrast. */
    private const float TEXT_CONTRAST = 4.5;

    public function __construct(
        private readonly RunAssistantPrompt $assistant,
        private readonly ThemeRegistry $registry,
        private readonly ThemeCatalogue $catalogue,
        private readonly ThemeDrafts $drafts,
    ) {}

    /**
     * @throws AssistantBudgetExceeded
     * @throws AssistantUnavailable
     * @throws ValidationException When the answer cannot be used (`description`).
     */
    public function handle(User $actor, string $description, string $locale): ThemeDraft
    {
        $output = $this->assistant->handle(
            AssistantFeature::Theme,
            new ThemeProposalAgent($locale, $this->themes($locale)),
            "Description of the site:\n{$description}",
            new CustomTheme,
            $actor,
        );

        $base = $output['base'] ?? null;
        $settings = $this->settings($output);

        if (! is_string($base) || $this->registry->find($base) === null
            || array_diff(StoredTheme::COLORS, array_keys($settings)) !== []) {
            throw $this->unusable();
        }

        $settings['text'] = $this->readableText($settings['text'], $settings['background']);

        $draft = new ThemeDraft(
            themeId: null,
            source: $base,
            name: $this->name($output['name'] ?? null),
            settings: $settings,
            version: null,
        );

        $record = $this->drafts->record($draft) ?? throw $this->unusable();

        try {
            $this->catalogue->make($record);
        } catch (InvalidArgumentException) {
            throw $this->unusable();
        }

        return $draft;
    }

    /**
     * @return array<string, array{name: string, description: string}>
     */
    private function themes(string $locale): array
    {
        return array_map(fn (Theme $theme): array => [
            'name' => (string) __("admin.themes.{$theme->slug()}.name", locale: $locale),
            'description' => (string) __("admin.themes.{$theme->slug()}.description", locale: $locale),
        ], $this->registry->all());
    }

    /**
     * The settings the theme form would accept; any other value is left out,
     * so it stays as in the base theme.
     *
     * @param  array<string, mixed>  $output
     * @return array<string, string>
     */
    private function settings(array $output): array
    {
        $settings = [];

        foreach (ThemeSettingRules::rules() as $setting => $rules) {
            $value = $output[$setting] ?? null;

            if (is_string($value) && trim($value) !== ''
                && Validator::make([$setting => trim($value)], [$setting => $rules])->passes()) {
                $settings[$setting] = trim($value);
            }
        }

        return $settings;
    }

    /** The text colour, darker or lighter when it is too close to the background. */
    private function readableText(string $text, string $background): string
    {
        [$front, $back] = [Color::parse($text), Color::parse($background)];

        if ($front->contrast($back) >= self::TEXT_CONTRAST) {
            return $text;
        }

        [$white, $black] = [new Color(1.0, 0.0, 0.0), new Color(0.0, 0.0, 0.0)];
        $away = $white->contrast($back) > $black->contrast($back) ? $white : $black;

        return $front->towards($away, $back, self::TEXT_CONTRAST)->hex();
    }

    /** Null leaves the name to the person. */
    private function name(mixed $name): ?string
    {
        $clean = is_string($name) ? Str::squish((string) preg_replace('/\p{Cc}/u', '', $name)) : '';

        return $clean === '' ? null : trim(Str::limit($clean, ThemeProposalAgent::NAME_MAX, ''));
    }

    private function unusable(): ValidationException
    {
        return ValidationException::withMessages(['description' => __('admin.themes.proposal.unusable')]);
    }
}
