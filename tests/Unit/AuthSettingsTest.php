<?php

declare(strict_types=1);

use Tardis\Auth\AuthSettings;
use Tardis\Settings\SettingsManager;

beforeEach(function () {
    $this->settings = app(SettingsManager::class);
});

test('redirect paths accept a same-site relative path', function () {
    $this->settings->set('auth.redirect-after-login', '/welcome');
    $this->settings->set('auth.redirect-after-logout', '/goodbye');

    $auth = app(AuthSettings::class);

    expect($auth->redirectAfterLogin())->toBe(url('/welcome'))
        ->and($auth->redirectAfterLogout())->toBe(url('/goodbye'));
});

test('redirect paths fall back for unsafe values', function (mixed $value) {
    $this->settings->set('auth.redirect-after-login', $value);
    $this->settings->set('auth.redirect-after-logout', $value);

    $auth = app(AuthSettings::class);

    expect($auth->redirectAfterLogin())->toBe(route('tardis.dashboard'))
        ->and($auth->redirectAfterLogout())->toBe(route('tardis.login'));
})->with([
    '//evil.test',
    'https://evil.test',
    '/\\evil',
    'javascript:alert(1)',
    ' /x',
    '',
]);

test('redirect paths fall back when the setting is missing', function () {
    $this->settings->save($this->settings->all()
        ->reject(fn ($setting) => str_starts_with($setting->getFullKey(), 'auth.redirect-after-'))
        ->map->toArray()
        ->values()
        ->all());

    $auth = app(AuthSettings::class);

    expect($auth->redirectAfterLogin())->toBe(route('tardis.dashboard'))
        ->and($auth->redirectAfterLogout())->toBe(route('tardis.login'));
});

test('password min length clamps to the safe range', function (mixed $value, int $expected) {
    $this->settings->set('auth.password-min-length', $value);

    expect(app(AuthSettings::class)->passwordMinLength())->toBe($expected);
})->with([
    [3, 8],
    [200, 128],
    ['abc', 8],
    [12, 12],
]);

test('the shipped preset paths keep the panel routes', function () {
    // Nothing saved serves the preset ("/admin/dashboard", "/admin/login"),
    // which must not override the real routes of a panel under any prefix.
    $auth = app(AuthSettings::class);

    expect($auth->redirectAfterLogin())->toBe(route('tardis.dashboard'))
        ->and($auth->redirectAfterLogout())->toBe(route('tardis.login'))
        ->and($auth->passwordMinLength())->toBe(8)
        ->and($auth->twoFactorRequired())->toBeFalse();
});
