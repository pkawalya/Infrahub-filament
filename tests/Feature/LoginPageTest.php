<?php

it('shows the sign-in page of every panel with a working form', function (string $path, string $title, bool $note) {
    $page = $this->get($path)->assertOk()->assertSee($title)->assertSee('ih-auth-side', false)->assertSee('current-password', false);
    $note ? $page->assertSee('Ask your project administrator') : $page->assertDontSee('Ask your project administrator');
})->with([
    ['/app/login', 'Every project, on one record', true],
    ['/admin/login', 'Platform administration', false],
    ['/client/login', 'Follow your project', false],
]);

it('uses the same layout for a forgotten password', function () {
    $this->get('/app/password-reset/request')->assertOk()->assertSee('ih-auth-side', false);
});
