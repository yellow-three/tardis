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
