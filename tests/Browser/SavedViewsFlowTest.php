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
 * One test that signs in (see BreadFlowTest): saved views are stored per user
 * and restore the listing refinements.
 */
test('a saved view restores the category search after filters are cleared', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/categories')
        ->assertSee('News')
        ->assertSee('Guides')
        ->type('#bread-search', 'News')
        ->assertDontSee('Guides')
        ->assertSee('News');

    // Save the current search as a named view.
    $page->click('[data-tardis-views-toggle]')
        ->type('[aria-label="'.__('tardis::bread.views.name').'"]', 'News only')
        ->press(__('tardis::bread.views.save'));

    // Reset the listing, then apply the saved view.
    $page->press(__('tardis::bread.clear_filters'))
        ->assertSee('Guides')
        ->assertSee('News');

    $page->click('[data-tardis-views-toggle]')
        ->click('[data-tardis-views-panel] button:has-text("News only")')
        ->assertDontSee('Guides')
        ->assertSee('News')
        ->assertNoJavaScriptErrors();
});
