<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tardis\Auth\PrivilegeGuard;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Models\Role;

class PrivilegeGuardMemoTestUser extends Authenticatable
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
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', PrivilegeGuardMemoTestUser::class);
    $this->artisan('migrate');
    $this->seed(PermissionSeeder::class);
});

test('super-admin memo is invalidated after a role change within the same request', function () {
    $target = PrivilegeGuardMemoTestUser::create(['name' => 'Target', 'email' => 'target@example.test']);
    $superRole = Role::where('slug', 'super-admin')->firstOrFail();

    $guard = app(PrivilegeGuard::class);

    expect($guard->isSuperAdmin($target))->toBeFalse();

    DB::table('tardis_role_user')->insert(['role_id' => $superRole->id, 'user_id' => $target->id]);
    $guard->forget();

    expect($guard->isSuperAdmin($target))->toBeTrue();
});
