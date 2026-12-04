<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Bread\BreadManager;
use Tardis\Demo\Models\DemoCategory;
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

    // Enable inline editing on the category name the way the BREAD editor would:
    // the field definition carries `inline: true`.
    $manager = app(BreadManager::class);
    $definition = $manager->find('categories')->toArray();
    foreach ($definition['fields'] as &$field) {
        if (($field['name'] ?? null) === 'name') {
            $field['inline'] = true;
        }
    }
    unset($field);
    $manager->save($definition);

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

afterEach(fn () => File::deleteDirectory($this->path));

/*
 * One test that signs in (see BreadFlowTest): inline editing goes through the
 * Livewire updateInline action from a real browser click and keyboard submit.
 */
test('a category name can be edited inline and stays saved after reload', function () {
    $news = DemoCategory::where('slug', 'news')->firstOrFail();

    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $cell = '[data-inline-field="name"][data-inline-id="'.$news->id.'"] [data-inline-display]';

    $page->navigate('/admin/categories')
        ->assertSeeIn($cell, 'News')
        ->click('[data-inline-id="'.$news->id.'"] [data-inline-display]')
        ->clear('[data-inline-id="'.$news->id.'"] [data-inline-input]')
        ->type('[data-inline-id="'.$news->id.'"] [data-inline-input]', 'Breaking News')
        ->keys('[data-inline-id="'.$news->id.'"] [data-inline-input]', 'Enter')
        ->assertSeeIn($cell, 'Breaking News');

    $page->navigate('/admin/categories')
        ->assertSeeIn($cell, 'Breaking News')
        ->assertNoJavaScriptErrors();

    expect($news->fresh()->name)->toBe('Breaking News');
});
