<?php

namespace App\Ai\Tools\Chat;

use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Enums\SocialNetwork;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\Settings\UpdateSiteSettingsRequest;
use App\Models\SiteSetting;
use App\Services\ChangeLog\ChangeRecorder;
use App\Support\Assistant\SiteSettingsProposal;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Proposes a change of a short list of site settings in the change set of
 * the message. Nothing is written to the settings: the proposal waits in the
 * set and takes effect when the person publishes it. Every other setting
 * (maintenance, indexing, integrations, theme, keys) is refused.
 */
final class SaveSiteSettingsDraftTool implements Tool
{
    use RespondsWithChatResult, ValidatesChatInput;

    public const string REQUIRED = 'Podaj co najmniej jedno ustawienie do zmiany.';

    public const string UNCHANGED = 'Bez zmian: podane wartości są już ustawione.';

    /** Settings kept once for the whole site. */
    private const array PLAIN = ['site_name', 'contact_email', 'contact_phone', 'address_line', 'postal_code', 'city'];

    /** Settings an empty value clears, besides the social links. */
    private const array CLEARABLE = ['address_line', 'postal_code', 'city'];

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Proposes a change of site settings: site name, contact e-mail and phone, address, social links and, '
            .'for the language of the message, the tagline, the footer text, the SEO title (up to 70 characters) and the SEO description '
            .'(up to 320). Nothing is changed now: the proposal waits in the change set and takes effect only when the person '
            .'publishes the set. An empty value clears a social link or the address, postal code or city; for every other setting an empty value is ignored. '
            .'Any other setting is refused.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        if (($denied = $this->context->authorize('update', SiteSetting::class)) !== null) {
            return $this->refused($denied);
        }

        $input = $this->input($request->all());

        if (is_string($input)) {
            return $this->refused($input);
        }

        [$values, $rulesInput, $ruleKeys] = $input;

        if ($values === []) {
            return $this->refused(self::REQUIRED);
        }

        $rules = Arr::only(UpdateSiteSettingsRequest::fieldRules(), $ruleKeys);

        if (($error = $this->firstError($rulesInput, $rules)) !== null) {
            return $this->refused($error);
        }

        $settings = SiteSetting::query()->find(SiteSetting::SINGLETON_ID) ?? new SiteSetting;
        $live = SiteSettingsProposal::values($settings, array_keys($values));
        $changes = array_filter($values, fn (?string $value, string $key): bool => ($live[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH);

        if ($changes === []) {
            return $this->refused(self::UNCHANGED);
        }

        try {
            app(ChangeRecorder::class)->propose($this->context->set, $settings, $changes);
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
        } catch (ChangeSetClosed) {
            return $this->refused(self::CLOSED);
        }

        return $this->encode([
            'status' => 'saved',
            'id' => SiteSetting::SINGLETON_ID,
            'editUrl' => route('admin.site-settings.edit'),
            'message' => 'Zapisano propozycję zmiany ustawień strony: wejdzie w życie dopiero po opublikowaniu zestawu.',
        ]);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'site_name' => $schema->string()->description('The name of the site.'),
            'contact_email' => $schema->string()->description('Public contact e-mail address.'),
            'contact_phone' => $schema->string()->description('Public contact phone number: digits, spaces, + ( ) - / .'),
            'address_line' => $schema->string()->description('Street and number. An empty string clears it.'),
            'postal_code' => $schema->string()->description('Postal code. An empty string clears it.'),
            'city' => $schema->string()->description('City. An empty string clears it.'),
            'social_links' => $schema->object(array_combine(
                SocialNetwork::values(),
                array_map(fn (string $network): Type => $schema->string()->description("https address of the {$network} profile."), SocialNetwork::values()),
            ))->description('Social profiles by network; every address must start with https://. An empty string clears the link.'),
            'tagline' => $schema->string()->description('Short tagline of the site in the language of the message.'),
            'footer_text' => $schema->string()->description('Footer text of the site in the language of the message.'),
            'seo_title' => $schema->string()->description('SEO title of the home page in the language of the message, up to 70 characters.'),
            'seo_description' => $schema->string()->description('SEO description of the home page in the language of the message, up to 320 characters.'),
        ];
    }

    /**
     * The proposed values by flat key and the same values shaped for the
     * panel rules; a refusal message when an argument is not on the list.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{0: array<string, string|null>, 1: array<string, mixed>, 2: list<string>}|string
     */
    private function input(array $arguments): array|string
    {
        $values = [];
        $rulesInput = [];
        $ruleKeys = [];

        foreach ($arguments as $name => $value) {
            $name = (string) $name;

            if (in_array($name, self::PLAIN, true)) {
                $pairs = [[$name, $name, $value]];
            } elseif (in_array($name, SiteSettingsProposal::TRANSLATED, true)) {
                $pairs = [["translations.{$this->context->locale}.{$name}", $name, $value]];
            } elseif ($name === 'social_links' && is_array($value)) {
                $pairs = array_map(fn (string|int $network, mixed $url): array => ["social_links.{$network}", "social_links.{$network}", $url], array_keys($value), $value);
            } elseif (in_array($name, SiteSettingsProposal::FIELDS, true)) {
                $pairs = [[$name, $name, $value]];
            } else {
                return $this->outsideTheList($name);
            }

            foreach ($pairs as [$key, $ruleKey, $raw]) {
                if (! SiteSettingsProposal::isAllowed($key)) {
                    return $this->outsideTheList($key);
                }

                if (! is_scalar($raw)) {
                    continue;
                }

                if (trim((string) $raw) === '') {
                    if (str_starts_with($key, 'social_links.') || in_array($key, self::CLEARABLE, true)) {
                        $values[$key] = null;
                    }

                    continue;
                }

                $values[$key] = trim((string) $raw);
                Arr::set($rulesInput, $ruleKey, $values[$key]);
                $ruleKeys[] = $ruleKey;
            }
        }

        return [$values, $rulesInput, $ruleKeys];
    }

    private function outsideTheList(string $name): string
    {
        return "Odmowa: ustawienia \"{$name}\" nie można zmienić tym narzędziem. Dozwolone: nazwa strony, e-mail, telefon, adres, linki społecznościowe, hasło i tekst stopki. Resztę zmień ręcznie w panelu.";
    }
}
