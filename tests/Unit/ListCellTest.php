<?php

declare(strict_types=1);

use Tardis\Bread\ListCell;

test('a field without the keys keeps the shown value untouched', function () {
    $cell = ListCell::make('<p>Hello &amp; goodbye</p>', ['name' => 'body']);

    expect($cell->text)->toBe('<p>Hello &amp; goodbye</p>')
        ->and($cell->title)->toBeNull();
});

test('strip_tags removes the tags, decodes entities and collapses whitespace', function () {
    $cell = ListCell::make("<p>Kalamata &amp; olive&nbsp;oil</p>\n<p>pressed</p>", ['strip_tags' => true]);

    expect($cell->text)->toBe('Kalamata & olive oil pressed')
        ->and($cell->title)->toBeNull();
});

test('escaped markup survives stripping as visible text', function () {
    $cell = ListCell::make('&lt;b&gt;bold&lt;/b&gt; and <i>real</i>', ['strip_tags' => true]);

    expect($cell->text)->toBe('<b>bold</b> and real');
});

test('strip_tags alone does not clip, so no hover title is added', function () {
    $cell = ListCell::make('<p>A calm and quiet harvest</p>', ['strip_tags' => true]);

    expect($cell->text)->toBe('A calm and quiet harvest')
        ->and($cell->title)->toBeNull();
});

test('display_length clips the text with an ellipsis and keeps the full text as the title', function () {
    $cell = ListCell::make('The quick brown fox jumps over', ['display_length' => 10]);

    expect($cell->text)->toBe('The quick…')
        ->and($cell->title)->toBe('The quick brown fox jumps over');
});

test('display_length is multibyte safe', function (string $text, int $length, string $clipped) {
    $cell = ListCell::make($text, ['display_length' => $length]);

    expect($cell->text)->toBe($clipped)
        ->and($cell->title)->toBe($text)
        ->and(mb_strlen($clipped, 'UTF-8'))->toBeLessThanOrEqual($length + 1); // … counts as one
})->with([
    'turkish' => ['Çalışma Özeti Hakkında Uzun Bir Metin', 12, 'Çalışma Özet…'],
    'arabic' => ['مرحبا بالعالم هذا نص طويل جداً', 10, 'مرحبا بالع…'],
]);

test('a text within the length is left as it is', function () {
    $cell = ListCell::make('Short text', ['display_length' => 20]);

    expect($cell->text)->toBe('Short text')
        ->and($cell->title)->toBeNull();
});

test('an invalid display_length is ignored', function (mixed $length) {
    $cell = ListCell::make('A text that is quite long indeed', ['display_length' => $length]);

    expect($cell->text)->toBe('A text that is quite long indeed')
        ->and($cell->title)->toBeNull();
})->with([
    'zero' => 0,
    'negative' => -5,
    'not a number' => 'abc',
    'boolean' => true,
    'empty string' => '',
]);

test('a numeric display_length string counts as a length', function () {
    $cell = ListCell::make('The quick brown fox jumps over', ['display_length' => '10']);

    expect($cell->text)->toBe('The quick…');
});

test('both keys strip first, then clip, and the title keeps the stripped text', function () {
    $cell = ListCell::make('<p>The quick &amp; brown fox</p>', ['strip_tags' => true, 'display_length' => 8]);

    expect($cell->text)->toBe('The quic…')
        ->and($cell->title)->toBe('The quick & brown fox');
});

test('null and blank values pass through untouched', function () {
    expect(ListCell::make(null, ['strip_tags' => true, 'display_length' => 5])->text)->toBeNull()
        ->and(ListCell::make(null, ['strip_tags' => true, 'display_length' => 5])->title)->toBeNull()
        ->and(ListCell::make('', ['strip_tags' => true, 'display_length' => 5])->text)->toBe('')
        ->and(ListCell::make('', ['strip_tags' => true, 'display_length' => 5])->title)->toBeNull();
});

test('a scalar shown value is clipped like a string', function () {
    $cell = ListCell::make(123456, ['display_length' => 3]);

    expect($cell->text)->toBe('123…');
});

test('a value the list would not show as text is handed back unchanged', function () {
    $cell = ListCell::make(['nested' => 'list'], ['strip_tags' => true, 'display_length' => 5]);

    expect($cell->text)->toBe(['nested' => 'list'])
        ->and($cell->title)->toBeNull();
});
