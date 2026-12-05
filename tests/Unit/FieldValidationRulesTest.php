<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Tardis\Bread\FieldValidationRules;

test('a regex rule containing a pipe stays a single rule', function () {
    $rules = FieldValidationRules::for([
        ['name' => 'colour', 'validation' => ['required', 'regex:/^(red|blue)$/']],
    ]);

    expect($rules['form.colour'])->toBe(['required', 'regex:/^(red|blue)$/']);

    expect(Validator::make(['form' => ['colour' => 'red']], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['form' => ['colour' => 'green']], $rules)->passes())->toBeFalse();
});

test('a pipe separated string is still split into rules', function () {
    $rules = FieldValidationRules::for([
        ['name' => 'title', 'validation' => 'required|max:5'],
    ]);

    expect($rules['form.title'])->toBe(['required', 'max:5']);
});

test('an optional field is made nullable so its other rules skip empty input', function () {
    $rules = FieldValidationRules::for([
        ['name' => 'site', 'validation' => ['url']],
    ]);

    expect($rules['form.site'])->toBe(['nullable', 'url']);
});

test('a field without validation is nullable', function () {
    expect(FieldValidationRules::for([['name' => 'note']])['form.note'])->toBe(['nullable']);
});

/**
 * @param  array<string, mixed>  $field
 */
function rowErrors(array $field, mixed $value, string $context = 'add'): array
{
    $form = [$field['name'] => $value];
    $validator = Validator::make(['form' => $form], FieldValidationRules::for([$field], $form, null, $context));

    return array_keys($validator->errors()->messages());
}

test('the sub-fields of a repeater are validated in every row', function () {
    $field = ['name' => 'links', 'type' => 'repeater', 'fields' => [
        ['name' => 'title', 'validation' => ['required', 'max:5']],
        ['name' => 'url', 'validation' => 'url'],
        'note',
    ]];

    expect(rowErrors($field, [['title' => 'ok', 'url' => 'https://a.test', 'note' => 'x']]))->toBe([])
        ->and(rowErrors($field, [['title' => 'ok', 'url' => ''], ['title' => 'too long', 'url' => 'nope']]))
        ->toBe(['form.links.1.title', 'form.links.1.url'])
        ->and(rowErrors($field, [['title' => '', 'note' => 'x']]))->toBe(['form.links.0.title'])
        ->and(rowErrors($field, ['not a row']))->toContain('form.links.0')
        ->and(rowErrors($field, 'not a list'))->toContain('form.links');
});

test('a blank repeater row is not required to be filled, as it is never stored', function () {
    $field = ['name' => 'links', 'type' => 'repeater', 'fields' => [
        ['name' => 'title', 'validation' => ['required']],
        ['name' => 'url', 'validation' => ['required', 'url']],
    ]];

    expect(rowErrors($field, [['title' => '', 'url' => '']]))->toBe([])
        ->and(rowErrors($field, []))->toBe([])
        ->and(rowErrors($field, null))->toBe([]);
});

test('a wildcard rule such as distinct compares the rows of a repeater', function () {
    $field = ['name' => 'links', 'type' => 'repeater', 'fields' => [['name' => 'title', 'validation' => ['distinct']]]];

    expect(rowErrors($field, [['title' => 'a'], ['title' => 'a']]))->not->toBe([])
        ->and(rowErrors($field, [['title' => 'a'], ['title' => 'b']]))->toBe([]);
});

test('has_many rows are validated, also when a required sub-field is missing', function () {
    $field = ['name' => 'comments', 'type' => 'has_many', 'relation' => 'comments', 'fields' => [
        ['name' => 'body', 'validation' => ['required', 'max:5']],
    ]];

    expect(rowErrors($field, [['id' => 1, 'body' => 'ok']]))->toBe([])
        ->and(rowErrors($field, [[]]))->toBe(['form.comments.0.body'])
        ->and(rowErrors($field, [['body' => 'too long']]))->toBe(['form.comments.0.body']);
});

test('a sub-field can have its own rules for adding and editing', function () {
    $field = ['name' => 'comments', 'type' => 'has_many', 'fields' => [
        ['name' => 'body', 'validation_add' => ['required'], 'validation_edit' => ['max:3']],
    ]];

    expect(rowErrors($field, [['body' => '']], 'add'))->toBe(['form.comments.0.body'])
        ->and(rowErrors($field, [['body' => '']], 'edit'))->toBe([])
        ->and(rowErrors($field, [['body' => 'long']], 'edit'))->toBe(['form.comments.0.body']);
});

test('a translatable repeater validates the rows of each locale', function () {
    config(['tardis.translation.validation' => 'all']);
    $field = ['name' => 'links', 'type' => 'repeater', 'translatable' => true, 'locales' => ['en', 'tr'], 'fields' => [
        ['name' => 'title', 'validation' => ['max:3']],
    ]];

    expect(rowErrors($field, ['en' => [['title' => 'ok']], 'tr' => [['title' => 'long']]]))->toBe(['form.links.tr.0.title']);
});

test('row fields without rules leave the field as it was', function () {
    $field = ['name' => 'links', 'type' => 'repeater', 'fields' => ['title', ['name' => 'url']]];

    expect(FieldValidationRules::for([$field]))->toBe(['form.links' => ['nullable']]);
});

test('messages() returns empty array when no field declares validation_messages', function () {
    expect(FieldValidationRules::messages([
        ['name' => 'title', 'validation' => ['required', 'max:5']],
    ]))->toBe([]);
});

test('messages() builds keys for a plain field', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'title',
            'validation' => ['required', 'max:120'],
            'validation_messages' => [
                'required' => 'Every post needs a title.',
                'max' => 'Keep it under :max characters.',
            ],
        ],
    ]);

    expect($messages)->toBe([
        'form.title.required' => 'Every post needs a title.',
        'form.title.*.required' => 'Every post needs a title.',
        'form.title.max' => 'Keep it under :max characters.',
        'form.title.*.max' => 'Keep it under :max characters.',
    ]);
});

test('messages() builds keys for a translatable field', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'title',
            'translatable' => true,
            'validation' => ['required'],
            'validation_messages' => ['required' => 'Title is required.'],
        ],
    ]);

    expect($messages)->toBe([
        'form.title.required' => 'Title is required.',
        'form.title.*.required' => 'Title is required.',
    ]);
});

test('messages() builds keys for an element_validation field', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'tags',
            'type' => 'tags',
            'element_validation' => ['string', 'max:20'],
            'validation_messages' => ['max' => 'Each tag must be short.'],
        ],
    ]);

    expect($messages['form.tags.max'])->toBe('Each tag must be short.')
        ->and($messages['form.tags.*.max'])->toBe('Each tag must be short.');
});

test('messages() builds keys for a repeater sub-field', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'addresses',
            'type' => 'repeater',
            'fields' => [
                [
                    'name' => 'street',
                    'validation' => ['required'],
                    'validation_messages' => ['required' => 'Street is required.'],
                ],
            ],
        ],
    ]);

    expect($messages)->toBe([
        'form.addresses.*.street.required' => 'Street is required.',
    ]);
});

test('messages() builds locale-wildcard keys for a translatable repeater sub-field', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'links',
            'type' => 'repeater',
            'translatable' => true,
            'locales' => ['en', 'tr'],
            'fields' => [
                [
                    'name' => 'title',
                    'validation' => ['required'],
                    'validation_messages' => ['required' => 'Title required.'],
                ],
            ],
        ],
    ]);

    expect($messages['form.links.*.title.required'])->toBe('Title required.')
        ->and($messages['form.links.*.*.title.required'])->toBe('Title required.');
});

test('messages() builds keys for a has_many sub-field', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'comments',
            'type' => 'has_many',
            'fields' => [
                [
                    'name' => 'body',
                    'validation' => ['required'],
                    'validation_messages' => ['required' => 'Body is required.'],
                ],
            ],
        ],
    ]);

    expect($messages)->toBe([
        'form.comments.*.body.required' => 'Body is required.',
    ]);
});

test('messages() resolves a locale map for the active locale and falls back when missing', function () {
    $field = [
        'name' => 'title',
        'validation' => ['max:120'],
        'validation_messages' => [
            'max' => ['en' => 'Keep the title under :max characters.', 'tr' => 'Başlık :max karakteri geçmesin.'],
        ],
    ];

    expect(FieldValidationRules::messages([$field], 'tr')['form.title.max'])
        ->toBe('Başlık :max karakteri geçmesin.');

    // A locale not in the map falls back to the first non-empty value, as
    // Translation::label() does.
    expect(FieldValidationRules::messages([$field], 'de')['form.title.max'])
        ->toBe('Keep the title under :max characters.');
});

test('messages() resolves a translation key', function () {
    app('translator')->addLines(['validation.custom.title_required' => 'Translated title required.'], 'en');

    $messages = FieldValidationRules::messages([
        [
            'name' => 'title',
            'validation' => ['required'],
            'validation_messages' => ['required' => 'validation.custom.title_required'],
        ],
    ], 'en');

    expect($messages['form.title.required'])->toBe('Translated title required.');
});

test('messages() ignores unusable entries', function () {
    $messages = FieldValidationRules::messages([
        [
            'name' => 'title',
            'validation' => ['required', 'max:5'],
            'validation_messages' => [
                '' => 'empty key',
                'required' => '',
                'max' => ['en' => 123],
                'email' => ['' => 'nope'],
                1 => 'numeric key',
            ],
        ],
    ]);

    expect($messages)->toBe([]);
});
