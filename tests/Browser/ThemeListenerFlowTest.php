<?php

declare(strict_types=1);

/**
 * R62 (theme store verification): `resources/js/app.js` registers the theme
 * store once via `whenAlpine()` (`Alpine.store('theme', themeStore())`), and
 * `init()` adds a single `matchMedia('(prefers-color-scheme: dark)')` change
 * listener. The script is loaded at the end of the layout body and
 * `wire:navigate` would re-execute body scripts on every SPA hop.
 *
 * There is no pre-load hook exposed by pest-plugin-browser's fluent visit()
 * API, so this test waits for the theme store to initialize after the first
 * admin page load, then instruments `MediaQueryList.prototype.addEventListener`
 * (and the legacy `addListener`) and counts only listeners added DURING the
 * subsequent wire:navigate hops. The count must stay at 0 (no new additions)
 * across 10+ sidebar navigations.
 *
 * Finding (2026-12-07): the count grew by 1 per wire:navigate hop (12 hops =>
 * 12) because the core script re-ran on each body swap and re-registered the
 * theme/toast listeners. Fixed by marking the core script `data-navigate-once`
 * and guarding the IIFE with `window.__tardisCore` so it only runs once per
 * full page load.
 */

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Browser\Support\BrowserUser;

beforeEach(function () {
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', BrowserUser::class);
    $this->path = sys_get_temp_dir().'/tardis-browser-'.uniqid();
    config()->set('tardis.bread.path', $this->path);

    $this->artisan('migrate');
    $this->artisan('tardis:demo');
    addBreadRoutes();

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

afterEach(fn () => File::deleteDirectory($this->path));

/*
 * One test that signs in (see BreadFlowTest): the theme store's matchMedia
 * listener must not be added again while wire:navigate moves between pages.
 */
test('the theme matchMedia listener does not pile up across wire:navigate hops', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    // Wait until the theme store has initialized (its init() already added the
    // one legitimate matchMedia listener before we start counting).
    $page->assertScript('!! (window.Alpine && window.Alpine.store && window.Alpine.store("theme"))', true);

    // Instrument AFTER the first full load (see file docblock): count any new
    // (prefers-color-scheme: dark) change listeners added from this point on.
    $page->script(<<<'JS'
        () => {
            window.__tardisThemeListeners = 0;
            const proto = window.MediaQueryList && window.MediaQueryList.prototype;
            if (! proto) {
                return;
            }

            const original = proto.addEventListener;
            proto.addEventListener = function (type, listener, options) {
                if (type === 'change' && this.media === '(prefers-color-scheme: dark)') {
                    window.__tardisThemeListeners++;
                }

                return original.call(this, type, listener, options);
            };

            const originalLegacy = proto.addListener;
            if (typeof originalLegacy === 'function') {
                proto.addListener = function (listener) {
                    if (this.media === '(prefers-color-scheme: dark)') {
                        window.__tardisThemeListeners++;
                    }

                    return originalLegacy.call(this, listener);
                };
            }
        }
    JS);

    $page->assertScript('window.__tardisThemeListeners', 0);

    // 12 real sidebar wire:navigate hops (alternating three admin pages).
    $destinations = [
        '/admin/posts',
        '/admin/categories',
        '/admin/dashboard',
        '/admin/posts',
        '/admin/categories',
        '/admin/dashboard',
        '/admin/posts',
        '/admin/categories',
        '/admin/dashboard',
        '/admin/posts',
        '/admin/categories',
        '/admin/posts',
    ];

    foreach ($destinations as $path) {
        $page->click('aside a[href$="'.$path.'"]')
            ->assertPathIs($path);
    }

    // No new matchMedia change listener was added during any navigation.
    $page->assertScript('window.__tardisThemeListeners', 0);

    // A toast dispatched after the hops must render exactly once (the
    // tardis-toast listener must not have been registered again per hop).
    $page->script("() => window.dispatchEvent(new CustomEvent('tardis-toast', {detail: {message: 'r62-once', type: 'info'}}))");
    $page->assertSee('r62-once')
        ->assertScript("() => Array.from(document.querySelectorAll('[role=\"status\"] span')).filter((el) => el.textContent.trim() === 'r62-once').length", 1);

    // The theme toggle still works after the navigations.
    $page->script("() => window.Alpine.store('theme').setMode('light')");
    $before = $page->script("() => document.documentElement.getAttribute('data-theme')");
    $page->script("() => window.Alpine.store('theme').toggle()");
    $after = $page->script("() => document.documentElement.getAttribute('data-theme')");

    expect($before)->toBe('tardis-light')
        ->and($after)->not->toBe($before)
        ->and($after)->toBeIn(['tardis-dark', 'tardis-light']);

    $page->assertNoJavaScriptErrors();
});
