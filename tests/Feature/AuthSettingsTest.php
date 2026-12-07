<?php

declare(strict_types=1);

use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tardis\Auth\UserAccounts;
use Tardis\Settings\SettingsManager;

class AuthSettingsTestUser extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::dropIfExists('users');
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->unique();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });

    Schema::dropIfExists('password_reset_tokens');
    Schema::create('password_reset_tokens', function (Blueprint $table) {
        $table->string('email')->primary();
        $table->string('token');
        $table->timestamp('created_at')->nullable();
    });

    config()->set('auth.providers.users.model', AuthSettingsTestUser::class);
    $this->artisan('migrate');

    $this->user = AuthSettingsTestUser::create([
        'name' => 'Ada',
        'email' => 'ada@example.test',
        'password' => Hash::make('correct-horse'),
    ]);
});

afterEach(function () {
    app(RateLimiter::class)->clear('ada@example.test|127.0.0.1');
});

test('a successful login redirects to the configured path', function () {
    app(SettingsManager::class)->set('auth.redirect-after-login', '/welcome');

    Livewire::test('tardis::pages.login')
        ->set('email', 'ada@example.test')
        ->set('password', 'correct-horse')
        ->call('login')
        ->assertRedirect(url('/welcome'));
});

test('an off-site login redirect falls back to the dashboard', function () {
    app(SettingsManager::class)->set('auth.redirect-after-login', 'https://evil.test');

    Livewire::test('tardis::pages.login')
        ->set('email', 'ada@example.test')
        ->set('password', 'correct-horse')
        ->call('login')
        ->assertRedirect(route('tardis.dashboard'));
});

test('logout redirects to the configured path', function () {
    app(SettingsManager::class)->set('auth.redirect-after-logout', '/goodbye');

    $this->actingAs($this->user)
        ->post(route('tardis.logout'))
        ->assertRedirect(url('/goodbye'));
});

test('user create and profile passwords follow the configured minimum length', function () {
    app(SettingsManager::class)->set('auth.password-min-length', 12);

    $rules = app(UserAccounts::class)->rules(null, true);

    expect($rules['userForm.password'])->toContain('min:12');

    $tooShort = Validator::make(
        ['userForm' => ['name' => 'A', 'email' => 'a@b.test', 'password' => 'short', 'password_confirmation' => 'short']],
        $rules,
    );
    $longEnough = Validator::make(
        ['userForm' => ['name' => 'A', 'email' => 'a@b.test', 'password' => 'exactly-12!!', 'password_confirmation' => 'exactly-12!!']],
        $rules,
    );

    expect($tooShort->fails())->toBeTrue()
        ->and($longEnough->fails())->toBeFalse();
});

test('reset password follows the configured minimum length', function () {
    app(SettingsManager::class)->set('auth.password-min-length', 12);

    $token = Password::createToken($this->user);

    Livewire::test('tardis::pages.reset-password', ['token' => $token])
        ->set('email', 'ada@example.test')
        ->set('password', 'short')
        ->set('passwordConfirmation', 'short')
        ->call('resetPassword')
        ->assertHasErrors('password');

    $token = Password::createToken($this->user->fresh());

    Livewire::test('tardis::pages.reset-password', ['token' => $token])
        ->set('email', 'ada@example.test')
        ->set('password', 'exactly-12!!')
        ->set('passwordConfirmation', 'exactly-12!!')
        ->call('resetPassword')
        ->assertHasNoErrors();

    expect(Hash::check('exactly-12!!', $this->user->fresh()->password))->toBeTrue();
});
