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
 * One test that signs in (see BreadFlowTest): the XLSX export is a Livewire
 * action that returns a file download. The Pest browser API here has no
 * download observer, so the test captures the download anchor Livewire creates
 * and also confirms the action completed without a JS error.
 */
test('the categories list exports an xlsx download', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/categories')
        ->assertSee('News');

    // Capture the temporary anchor Livewire uses to trigger a file download.
    $page->assertScript("function() {
        window.__tardisDownloads = [];
        const originalClick = HTMLAnchorElement.prototype.click;
        HTMLAnchorElement.prototype.click = function (...args) {
            if (this.download) {
                window.__tardisDownloads.push({ name: this.download, href: this.href });
            }
            return originalClick.apply(this, args);
        };
        const originalCreateObjectURL = URL.createObjectURL.bind(URL);
        URL.createObjectURL = function (obj) {
            const url = originalCreateObjectURL(obj);
            const type = (obj && obj.type) ? obj.type : '';
            window.__tardisDownloads.push({ name: '', href: url, type: type });
            return url;
        };
        return true;
    }", true);

    $page->press(__('tardis::bread.export_xlsx'))
        ->wait(1)
        ->assertScript("function() {
            return window.__tardisDownloads.some(function (d) {
                return (d.name || '').endsWith('.xlsx')
                    || d.type === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            });
        }", true)
        ->assertNoJavaScriptErrors();
});
