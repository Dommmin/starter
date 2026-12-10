<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('a public page sends the dialog form only when asked for it', function () {
    $this->get(route('articles.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('contactModal')
            ->reloadOnly('contactModal', fn (AssertableInertia $reload) => $reload
                ->where('contactModal.token', fn (string $token) => $token !== '')));
});

test('the panel does not offer the dialog form', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->reload(fn (AssertableInertia $reload) => $reload->missing('contactModal'), only: ['contactModal']));
});
