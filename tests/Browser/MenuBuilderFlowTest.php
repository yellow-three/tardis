<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Menu\MenuOverlay;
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

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
    app(MenuOverlay::class)->reset();
});

afterEach(function () {
    app(MenuOverlay::class)->reset();
    File::deleteDirectory($this->path);
});

/*
 * One test that signs in (see BreadFlowTest): dragging is a real pointer drag
 * through SortableJS, which no Livewire::test() call exercises.
 */
test('an item dragged onto another one is listed under it in the sidebar', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/menus')
        ->assertSee(__('tardis::menu_builder.drag_hint'))
        ->drag('[data-menu-item="tardis.media.index"] [data-drag-handle]', '[data-menu-children="tardis.dashboard"]')
        ->wait(1)
        ->assertPresent('[data-menu-children="tardis.dashboard"] [data-menu-item="tardis.media.index"]');

    expect(app(MenuOverlay::class)->items()['tardis.media.index']['parent'] ?? null)->toBe('tardis.dashboard');

    // The dashboard becomes a group that still links to itself, with media inside.
    $page->navigate('/admin/dashboard')
        ->assertPresent('aside details a[href$="/admin/dashboard"]')
        ->assertPresent('aside details a[href$="/admin/media"]')
        ->assertNoJavaScriptErrors();
});
