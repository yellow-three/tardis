<?php

declare(strict_types=1);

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
    $this->artisan('migrate');

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

/*
 * One test that signs in (see BreadFlowTest): the locale is switched through the
 * header picker, which stores it the same way LocaleController does.
 */
test('a signed-in user can switch the dashboard to Arabic RTL with the sidebar on the right', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->select('#tardis-locale', 'ar')
        ->wait(1)
        ->assertAttribute('html[lang]', 'dir', 'rtl')
        ->assertAttribute('html[lang]', 'lang', 'ar');

    $page->assertScript("function() {
        const aside = document.querySelector('.drawer-side aside');
        if (!aside) return false;
        const rect = aside.getBoundingClientRect();
        return rect.left > (window.innerWidth / 2) && rect.width > 0;
    }", true)
        ->assertNoJavaScriptErrors();
});
