<?php

declare(strict_types=1);

test('the login language picker switches the page to Arabic and back to English', function () {
    visit('/admin/login')
        ->assertSee(__('tardis::auth.log_in'))
        ->assertAttribute('html[lang]', 'dir', 'ltr')
        ->assertAttribute('html[lang]', 'lang', 'en')
        ->select('#tardis-auth-locale', 'ar')
        ->assertSee(__('tardis::auth.log_in', [], 'ar'))
        ->assertSee(__('tardis::auth.email_address', [], 'ar'))
        ->assertAttribute('html[lang]', 'dir', 'rtl')
        ->assertAttribute('html[lang]', 'lang', 'ar')
        ->select('#tardis-auth-locale', 'en')
        ->assertSee(__('tardis::auth.log_in', [], 'en'))
        ->assertAttribute('html[lang]', 'dir', 'ltr')
        ->assertAttribute('html[lang]', 'lang', 'en')
        ->assertNoJavaScriptErrors();
});
