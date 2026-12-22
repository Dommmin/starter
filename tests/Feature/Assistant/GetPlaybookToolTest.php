<?php

use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\GetPlaybookTool;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\User;
use App\Support\Assistant\ChatPlaybooks;
use Laravel\Ai\Tools\Request;

function playbookTool(): GetPlaybookTool
{
    return new GetPlaybookTool;
}

test('it returns a checklist for each playbook', function () {
    foreach (ChatPlaybooks::NAMES as $name) {
        expect((string) playbookTool()->handle(new Request(['name' => $name])))->toBe(ChatPlaybooks::text($name));
    }

    $newSite = (string) playbookTool()->handle(new Request(['name' => 'new_site']));

    expect($newSite)->toContain('show_site')
        ->toContain('home page sections')
        ->toContain('header and footer menu')
        ->toContain('save_site_settings')
        ->toContain('[DO UZUPEŁNIENIA]')
        ->toContain('come from the starter')
        ->toContain('only address, postal code, city and social links can be cleared')
        ->not->toContain('or clear them')
        ->toContain('never invent contact details');

    expect(strpos($newSite, 'save_site_settings'))->toBeLessThan(strpos($newSite, 'Write the pages'));
});

test('it lists the available names for an unknown playbook', function () {
    $result = (string) playbookTool()->handle(new Request(['name' => 'hack_site']));

    expect($result)->toContain('new_site')->toContain('blog_posts')->toContain('tone_change');
});

test('it changes nothing', function () {
    playbookTool()->handle(new Request(['name' => 'new_site']));
    playbookTool()->handle(new Request(['name' => 'nope']));

    expect(ChangeEntry::query()->count())->toBe(0);
});

test('it gives the agent the get_playbook tool', function () {
    $user = User::factory()->admin()->create();
    $agent = new SiteBuilderAgent(new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), 'en'));

    expect(collect($agent->tools())->contains(fn ($tool): bool => $tool instanceof GetPlaybookTool))->toBeTrue()
        ->and((string) $agent->instructions())->toContain('call get_playbook');
});
