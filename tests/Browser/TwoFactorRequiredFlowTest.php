<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Auth\Abilities;
use Tardis\Auth\RoleAuthorizationPlugin;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Models\Permission;
use Tardis\Models\Role;
use Tardis\Plugins\PluginManager;
use Tardis\Settings\SettingsManager;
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

    $manager = app(PluginManager::class);
    $manager->register('tardis-authorization', RoleAuthorizationPlugin::class);
    $manager->enableByDefault('tardis-authorization');
    $this->seed(PermissionSeeder::class);

    $role = Role::create(['name' => 'Staff', 'slug' => 'staff-browser-2fa']);
    $role->permissions()->attach(Permission::where('slug', Abilities::ACCESS)->value('id'));

    $user = BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
    DB::table('tardis_role_user')->insert(['role_id' => $role->id, 'user_id' => $user->id]);

    app(SettingsManager::class)->set('auth.two-factor', true);
});

test('signing in redirects to the profile when two-factor is required', function () {
    visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/profile')
        ->assertSee(__('tardis::profile.two_factor_required'))
        ->assertNoJavaScriptErrors();
});
