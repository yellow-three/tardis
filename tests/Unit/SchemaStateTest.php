<?php

declare(strict_types=1);

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tardis\Support\SchemaState;

test('it reads the table list once for several hasTable calls', function () {
    $this->artisan('migrate');

    $state = app(SchemaState::class);
    $state->forget();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $state->hasTable('tardis_roles');
    $queriesForFirstCall = count(DB::getQueryLog());

    expect($state->hasTable('tardis_roles'))->toBeTrue()
        ->and($state->hasTable('tardis_permissions'))->toBeTrue()
        ->and($state->hasTable('definitely_missing_table'))->toBeFalse();

    expect(count(DB::getQueryLog()))->toBe($queriesForFirstCall);
});

test('forget makes a newly created table visible', function () {
    $this->artisan('migrate');

    $state = app(SchemaState::class);
    $state->forget();

    expect($state->hasTable('tmp_schema_state_test'))->toBeFalse();

    Schema::create('tmp_schema_state_test', function (Blueprint $table) {
        $table->id();
    });

    expect($state->hasTable('tmp_schema_state_test'))->toBeFalse();

    $state->forget();

    expect($state->hasTable('tmp_schema_state_test'))->toBeTrue();
});

test('a MigrationsEnded event clears the cached table list', function () {
    $this->artisan('migrate');

    $state = app(SchemaState::class);
    $state->forget();
    $state->hasTable('tardis_roles');

    Schema::create('tmp_schema_state_migrated', function (Blueprint $table) {
        $table->id();
    });

    expect($state->hasTable('tmp_schema_state_migrated'))->toBeFalse();

    Event::dispatch(new MigrationsEnded('up'));

    expect($state->hasTable('tmp_schema_state_migrated'))->toBeTrue();
});
