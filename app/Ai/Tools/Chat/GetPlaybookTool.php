<?php

namespace App\Ai\Tools\Chat;

use App\Support\Assistant\ChatPlaybooks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Returns a static checklist for a large task. Read-only, changes nothing.
 */
final class GetPlaybookTool implements Tool
{
    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Returns a step-by-step checklist for a large task: new_site (a whole website), '
            .'blog_posts (several articles) or tone_change (rewriting many pages). Read-only.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $name = (string) ($request->all()['name'] ?? '');

        return ChatPlaybooks::text($name)
            ?? 'Unknown playbook. Available: '.implode(', ', ChatPlaybooks::NAMES).'.';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->enum(ChatPlaybooks::NAMES)
                ->description('Playbook to load.')
                ->required(),
        ];
    }
}
