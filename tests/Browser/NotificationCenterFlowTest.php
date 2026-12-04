<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Facades\Tardis;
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
    $this->artisan('migrate');

    $this->ada = BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

/*
 * One test that signs in (see BreadFlowTest): the notification bell is a
 * Livewire component, so marking one read is exercised in the browser.
 */
test('the notification center shows a notification and marks it read', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    // The app's own way to notify a panel user (see PanelExperienceTest).
    Tardis::notify($this->ada, 'Backup done', 'All good');

    $page->navigate('/admin/dashboard')
        ->assertSeeIn('[data-tardis-notifications-count]', '1')
        ->click('[data-tardis-notifications-bell]')
        ->assertSee('Backup done')
        ->assertSee('All good')
        ->click('[data-tardis-notifications-panel] ul button')
        ->assertNotPresent('[data-tardis-notifications-count]')
        ->assertNoJavaScriptErrors();
});
