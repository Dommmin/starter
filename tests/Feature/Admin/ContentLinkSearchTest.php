<?php

use App\Models\ArticleTranslation;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->admin()->withTwoFactor()->create();
});

test('the editor finds published content of the language as site paths', function () {
    ArticleTranslation::factory()->published()->create(['locale' => 'en', 'title' => 'Pricing guide', 'slug' => 'pricing-guide']);
    ArticleTranslation::factory()->create(['locale' => 'en', 'title' => 'Pricing draft', 'slug' => 'pricing-draft']);
    ArticleTranslation::factory()->published()->create(['locale' => 'pl', 'title' => 'Pricing po polsku', 'slug' => 'cennik']);

    $response = $this->actingAs($this->admin)
        ->getJson(route('admin.content-links', ['q' => 'Pricing', 'locale' => 'en']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.title', 'Pricing guide')
        ->assertJsonPath('results.0.type', 'article');

    expect($response->json('results.0.url'))->toStartWith('/')->toEndWith('/articles/pricing-guide');
});

test('a short phrase or an unknown language is rejected', function () {
    $this->actingAs($this->admin)
        ->getJson(route('admin.content-links', ['q' => 'a', 'locale' => 'xx']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['q', 'locale']);
});

test('a user without panel access cannot search', function () {
    $this->actingAs(User::factory()->create())
        ->getJson(route('admin.content-links', ['q' => 'Pricing', 'locale' => 'en']))
        ->assertForbidden();
});
