<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Auth\Abilities;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Models\Permission;
use Tardis\Models\Role;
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
    $this->seed(PermissionSeeder::class);

    $this->ada = BrowserUser::create([
        'name' => 'Ada',
        'email' => 'ada@example.test',
        'password' => Hash::make('correct horse'),
    ]);

    $superAdmin = Role::where('slug', 'super-admin')->firstOrFail();
    DB::table('tardis_role_user')->insert([
        'role_id' => $superAdmin->id,
        'user_id' => $this->ada->id,
    ]);
});

test('a role can be edited from the roles page and the new permission is saved', function () {
    $access = Permission::where('slug', Abilities::ACCESS)->firstOrFail();
    $manageRoles = Permission::where('slug', Abilities::ROLES)->firstOrFail();

    $editor = Role::create(['name' => 'Editor', 'slug' => 'editor']);
    $editor->permissions()->sync([$access->id]);

    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $page->navigate('/admin/roles')
        ->assertSee('Editor')
        ->click('[wire\:key="role-'.$editor->id.'"] .card-actions button:not(.text-error)')
        ->assertSee(__('tardis::roles.edit_role_permissions'))
        ->assertVisible('input[type="checkbox"][value="'.$access->id.'"]')
        ->click('input[type="checkbox"][value="'.$manageRoles->id.'"]')
        ->press(__('tardis::roles.save'))
        ->assertDontSee(__('tardis::roles.edit_role_permissions'))
        ->assertSeeIn('[wire\:key="role-'.$editor->id.'"]', $manageRoles->slug)
        ->assertNoJavaScriptErrors();

    expect($editor->fresh()->permissions->pluck('slug')->all())
        ->toContain($manageRoles->slug);
});
