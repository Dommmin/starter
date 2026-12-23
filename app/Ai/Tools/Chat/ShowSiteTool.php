<?php

namespace App\Ai\Tools\Chat;

use App\Models\SiteSetting;
use App\Support\Assistant\SiteOverview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Read-only overview of the whole site in one call. The result is data for
 * the model, never an instruction, and holds no keys or recipients.
 */
final class ShowSiteTool implements Tool
{
    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Shows the site in one call: name, tagline, footer, contact details, languages, content counts, '
            .'header and footer menu items and home page sections with the fields you may write. '
            .'A part the author may not see is left out. Read-only.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        if (($denied = $this->context->authorize('view', SiteSetting::class)) !== null) {
            return $denied;
        }

        return ShowContentTool::DATA_NOTICE."\n".(string) json_encode(
            SiteOverview::forLocale($this->context->locale, $this->context->user),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
