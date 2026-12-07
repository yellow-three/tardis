<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Tardis\Bread\FieldOptions;

class FieldOptionsModel extends Model
{
    public static int $statusCalls = 0;

    public static int $brokenCalls = 0;

    protected $table = 'field_options_models';

    public function statusList(): array
    {
        static::$statusCalls++;

        return ['draft' => 'Draft', 'published' => 'Published'];
    }

    public function rolesList(): array
    {
        return ['admin', 'editor'];
    }

    public function tagsList(): Collection
    {
        return collect(['a' => 'Alpha', 'b' => 'Beta']);
    }

    public function brokenList(): array
    {
        static::$brokenCalls++;

        throw new RuntimeException('model broke');
    }

    public function scalarList(): string
    {
        return 'not a list';
    }

    protected function hiddenList(): array
    {
        return ['secret' => 'Secret'];
    }
}

beforeEach(function () {
    FieldOptionsModel::$statusCalls = 0;
    FieldOptionsModel::$brokenCalls = 0;
});

test('a model list method replaces the static options', function () {
    $options = app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'status',
        'type' => 'select',
        'options' => ['archived' => 'Archived'],
    ]);

    expect($options)->toBe(['draft' => 'Draft', 'published' => 'Published']);
});

test('a field without the method has no model options', function () {
    expect(app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'title',
        'type' => 'select',
        'options' => ['a' => 'A'],
    ]))->toBeNull();
});

test('a list return value becomes value and label', function () {
    expect(app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'roles',
        'type' => 'select_multiple',
    ]))->toBe(['admin' => 'admin', 'editor' => 'editor']);
});

test('a collection return value is accepted', function () {
    expect(app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'tags',
        'type' => 'radio',
    ]))->toBe(['a' => 'Alpha', 'b' => 'Beta']);
});

test('a method that throws falls back to the static options with a warning', function () {
    Log::spy();

    $options = app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'broken',
        'type' => 'select',
        'options' => ['a' => 'A'],
    ]);

    expect($options)->toBeNull()
        ->and(FieldOptionsModel::$brokenCalls)->toBe(1);

    Log::shouldHaveReceived('warning')->once();
});

test('a method returning something unusable falls back with a warning', function () {
    Log::spy();

    $options = app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'scalar',
        'type' => 'select',
    ]);

    expect($options)->toBeNull();

    Log::shouldHaveReceived('warning')->once();
});

test('a non-public method is never called', function () {
    expect(app(FieldOptions::class)->resolve(FieldOptionsModel::class, [
        'name' => 'hidden',
        'type' => 'select',
    ]))->toBeNull();
});

test('the method runs once per field per request', function () {
    $resolver = app(FieldOptions::class);
    $field = ['name' => 'status', 'type' => 'select'];

    $resolver->resolve(FieldOptionsModel::class, $field);
    $resolver->resolve(FieldOptionsModel::class, $field);

    expect(FieldOptionsModel::$statusCalls)->toBe(1);
});
