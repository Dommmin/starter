<?php

namespace App\Providers;

use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Agents\ThemeProposalAgent;
use App\Jobs\RunChatMessage;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Ai\Responses\TextResponse;

/**
 * Answers the chat messages and the theme proposals of the browser E2E suite
 * with faked models, so the journeys need no AI provider. Off unless
 * assistant.chat.e2e_fake is set (AI_CHAT_E2E_FAKE) and never in production.
 * One prompt of the chat makes the real tool loop save a draft page and then
 * answer with text; a theme proposal is always the same one.
 */
class AssistantChatE2eFakeProvider extends ServiceProvider
{
    /**
     * Title and body of the page the faked model asks for; the address is
     * the one the tool derives from the title.
     */
    public const string PAGE_TITLE = 'E2E assistant page';

    public const string PAGE_SLUG = 'e2e-assistant-page';

    public const string PAGE_BODY = 'Synthetic body of the E2E assistant page.';

    public const string ANSWER = 'Created a draft page.';

    public const string THEME_NAME = 'E2E proposed theme';

    /**
     * Bootstrap the fake for this process and for every chat message a
     * worker picks up later.
     */
    public function boot(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->fake();
        $this->fakeThemeProposals();

        // A faked sequence is consumed step by step, and a Horizon worker
        // keeps this provider booted for many messages, so every message
        // starts again with the tool call and the answer behind it.
        Queue::before(function (JobProcessing $event): void {
            if ($event->job->resolveName() === RunChatMessage::class) {
                $this->fake();
            }
        });
    }

    /**
     * Whether the fake may answer messages in this process.
     */
    public function enabled(): bool
    {
        return config('assistant.chat.e2e_fake') === true && ! $this->app->isProduction();
    }

    /**
     * The two steps of one message: the tool call of the page draft tool,
     * which the package runs for real, and the text answer.
     */
    private function fake(): void
    {
        SiteBuilderAgent::fake([
            new ToolCall('e2e_tool_call', 'SavePageDraftTool', [
                'title' => self::PAGE_TITLE,
                'body_markdown' => self::PAGE_BODY,
            ]),
            new TextResponse(self::ANSWER, new TextUsage(120, 30), new Meta('anthropic', 'claude-haiku-4-5')),
        ]);
    }

    /**
     * The same readable proposal for every description.
     */
    private function fakeThemeProposals(): void
    {
        ThemeProposalAgent::fake(function (): StructuredTextResponse {
            $proposal = [
                'name' => self::THEME_NAME,
                'base' => 'studio',
                'primary' => '#b4521e',
                'background' => '#fffaf3',
                'text' => '#2a1c12',
                'layout' => ThemeProposalAgent::AS_IN_BASE,
                'headingFont' => 'fraunces',
                'bodyFont' => ThemeProposalAgent::AS_IN_BASE,
                'radius' => 'medium',
                'effect' => 'none',
            ];

            return new StructuredTextResponse(
                $proposal,
                json_encode($proposal, JSON_THROW_ON_ERROR),
                new TextUsage(900, 100),
                new Meta('anthropic', 'claude-haiku-4-5'),
            );
        });
    }
}
