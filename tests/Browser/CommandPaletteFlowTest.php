<?php

declare(strict_types=1);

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
 * One test that signs in (see BreadFlowTest): the command palette is a global
 * Alpine component; the shortcut, filtering and Escape handling are exercised
 * end to end.
 */
test('the command palette opens, filters pages, navigates, and closes on Escape', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/dashboard')
        ->keys('body:not([data-none])', 'Control+k')
        ->assertVisible('[data-tardis-command-palette] input[role="combobox"]')
        ->type('[data-tardis-command-palette] input[role="combobox"]', 'Categ')
        ->assertSee('Categories')
        ->click('[data-tardis-command-palette] a[href$="/admin/categories"]')
        ->assertPathIs('/admin/categories');

    $page->navigate('/admin/dashboard')
        ->keys('body:not([data-none])', 'Control+k')
        ->assertVisible('[data-tardis-command-palette] input[role="combobox"]')
        ->keys('[data-tardis-command-palette] input[role="combobox"]', 'Escape')
        ->assertScript("function() {
            const dialog = document.querySelector('[data-tardis-command-palette] [role=\"dialog\"]');
            return !!dialog && getComputedStyle(dialog).display === 'none';
        }", true)
        ->assertNoJavaScriptErrors();
});
