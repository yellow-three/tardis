<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Models\Role;

class UsersPageQueryCountTestUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::dropIfExists('users');
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->nullable();
        $table->string('password')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', UsersPageQueryCountTestUser::class);

    $this->artisan('migrate');
    $this->seed(PermissionSeeder::class);

    $this->admin = UsersPageQueryCountTestUser::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'x']);
    $this->actingAs($this->admin);
});

function countUsersPageQueries(): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test('tardis::pages.users')->assertOk();

    return count(DB::getQueryLog());
}

test('the users page renders with a constant number of queries regardless of user count', function () {
    $role = Role::create(['name' => 'Staff', 'slug' => 'staff']);

    // Warm one-off caches (schema listing, etc.) before measuring.
    Livewire::test('tardis::pages.users')->assertOk();

    foreach (range(1, 3) as $i) {
        $user = UsersPageQueryCountTestUser::create(['name' => "User {$i}", 'email' => "user{$i}@example.test", 'password' => 'x']);
        DB::table('tardis_role_user')->insert(['role_id' => $role->id, 'user_id' => $user->id]);
    }

    $countWithThree = countUsersPageQueries();

    foreach (range(4, 10) as $i) {
        $user = UsersPageQueryCountTestUser::create(['name' => "User {$i}", 'email' => "user{$i}@example.test", 'password' => 'x']);
        DB::table('tardis_role_user')->insert(['role_id' => $role->id, 'user_id' => $user->id]);
    }

    $countWithTen = countUsersPageQueries();

    expect($countWithTen)->toBe($countWithThree)
        ->and($countWithThree)->toBeLessThan(40);
});
