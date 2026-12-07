<?php

declare(strict_types=1);

use Tardis\Formfields\DynamicInput;

test('constructing DynamicInput raises a deprecation that names the class and 2.0', function () {
    $messages = [];

    set_error_handler(function (int $level, string $message) use (&$messages): bool {
        $messages[] = [$level, $message];

        return true;
    }, E_USER_DEPRECATED);

    try {
        new DynamicInput;
    } finally {
        restore_error_handler();
    }

    expect($messages)->toHaveCount(1)
        ->and($messages[0][0])->toBe(E_USER_DEPRECATED)
        ->and($messages[0][1])->toBe('Tardis\Formfields\DynamicInput is deprecated and will be removed in Tardis 2.0 with no replacement.');
});

test('DynamicInput builder still works unchanged', function () {
    set_error_handler(static fn (): bool => true, E_USER_DEPRECATED);

    try {
        $input = (new DynamicInput)
            ->addText('name', 'Alice', 'Name')
            ->addSelect('role', ['admin' => 'Admin', 'user' => 'User'], 'admin', 'Role')
            ->addNumber('age', 30, 'Age', 0, 120)
            ->addCheckboxes('tags', ['a' => 'A', 'b' => 'B'], ['a'], 'Tags')
            ->addRadios('size', ['s' => 'S', 'm' => 'M'], 'm', 'Size')
            ->addSwitch('active', true, 'Active');

        $input->removeField('role');
        $input->reorderFields(['active', 'name']);

        $fields = $input->toArray();
    } finally {
        restore_error_handler();
    }

    expect(array_column($fields, 'key'))->toBe(['active', 'name', 'age', 'tags', 'size'])
        ->and($fields[0])->toBe([
            'key' => 'active',
            'value' => true,
            'label' => 'Active',
            'type' => 'switch',
        ])
        ->and($fields[1])->toBe([
            'key' => 'name',
            'value' => 'Alice',
            'label' => 'Name',
            'type' => 'text',
        ])
        ->and($fields[2])->toBe([
            'key' => 'age',
            'value' => 30,
            'label' => 'Age',
            'type' => 'number',
            'min' => 0,
            'max' => 120,
        ])
        ->and($fields[3])->toBe([
            'key' => 'tags',
            'value' => ['a'],
            'label' => 'Tags',
            'type' => 'checkboxes',
            'options' => ['a' => 'A', 'b' => 'B'],
        ])
        ->and($fields[4])->toBe([
            'key' => 'size',
            'value' => 'm',
            'label' => 'Size',
            'type' => 'radios',
            'options' => ['s' => 'S', 'm' => 'M'],
        ]);

    set_error_handler(static fn (): bool => true, E_USER_DEPRECATED);

    try {
        $fromArray = DynamicInput::fromArray([['key' => 'x', 'value' => 1, 'label' => 'X', 'type' => 'text']]);
        $fromJson = DynamicInput::fromJson('[{"key":"y","value":"2","label":"Y","type":"text"}]');
    } finally {
        restore_error_handler();
    }

    expect($fromArray->toArray())->toBe([['key' => 'x', 'value' => 1, 'label' => 'X', 'type' => 'text']])
        ->and($fromJson->toArray())->toBe([['key' => 'y', 'value' => '2', 'label' => 'Y', 'type' => 'text']]);
});
