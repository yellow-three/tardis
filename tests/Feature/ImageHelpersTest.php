<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Tardis\Support\ImageUrl;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('media');
});

it('resolves a stored image path to its disk url', function () {
    Storage::disk('public')->put('photo.jpg', 'content');

    expect(tardis_image('photo.jpg'))->toBe(Storage::disk('public')->url('photo.jpg'));
});

it('returns the default for an empty image path', function () {
    expect(tardis_image(null, '/fallback.png'))->toBe('/fallback.png')
        ->and(tardis_image('', '/fallback.png'))->toBe('/fallback.png')
        ->and(tardis_image(null))->toBeNull();
});

it('returns absolute and root-relative image urls unchanged', function () {
    expect(tardis_image('https://example.com/a.png'))->toBe('https://example.com/a.png')
        ->and(tardis_image('http://example.com/a.png'))->toBe('http://example.com/a.png')
        ->and(tardis_image('//cdn.example.com/a.png'))->toBe('//cdn.example.com/a.png')
        ->and(tardis_image('/static/x.png'))->toBe('/static/x.png');
});

it('uses the first non-empty string from an array image value', function () {
    expect(tardis_image(['', null, 'photo.jpg', 'other.jpg']))->toBe(Storage::disk('public')->url('photo.jpg'))
        ->and(tardis_image([null, ''], '/fallback.png'))->toBe('/fallback.png');
});

it('returns the default for non-string non-array image values', function () {
    expect(tardis_image(123, '/fallback.png'))->toBe('/fallback.png')
        ->and(tardis_image((object) ['path' => 'x'], '/fallback.png'))->toBe('/fallback.png');
});

it('resolves an image on an explicit disk', function () {
    Storage::disk('media')->put('photo.jpg', 'content');

    expect(tardis_image('photo.jpg', null, 'media'))->toBe(Storage::disk('media')->url('photo.jpg'));
});

it('resolves a thumbnail url when the thumbnail file exists', function () {
    Storage::disk('public')->put('photo.jpg', 'content');
    Storage::disk('public')->put('photo-small.jpg', 'thumb');

    expect(tardis_thumbnail('photo.jpg', 'small'))->toBe(Storage::disk('public')->url('photo-small.jpg'));
});

it('falls back to the original image url when the thumbnail is missing', function () {
    Storage::disk('public')->put('photo.jpg', 'content');

    expect(tardis_thumbnail('photo.jpg', 'small'))->toBe(Storage::disk('public')->url('photo.jpg'));
});

it('returns the default for an empty thumbnail path', function () {
    expect(tardis_thumbnail(null, 'small', '/fallback.png'))->toBe('/fallback.png')
        ->and(tardis_thumbnail('', 'small'))->toBeNull();
});

it('keeps absolute and root-relative urls unchanged for thumbnails', function () {
    expect(tardis_thumbnail('https://example.com/a.png', 'small'))->toBe('https://example.com/a.png')
        ->and(tardis_thumbnail('/static/x.png', 'small'))->toBe('/static/x.png');
});

it('resolves a thumbnail on an explicit disk', function () {
    Storage::disk('media')->put('photo.jpg', 'content');
    Storage::disk('media')->put('photo-small.jpg', 'thumb');

    expect(tardis_thumbnail('photo.jpg', 'small', null, 'media'))->toBe(Storage::disk('media')->url('photo-small.jpg'));
});

it('exposes short image() and thumbnail() helpers that delegate', function () {
    Storage::disk('public')->put('photo.jpg', 'content');
    Storage::disk('public')->put('photo-small.jpg', 'thumb');

    expect(function_exists('image'))->toBeTrue()
        ->and(function_exists('thumbnail'))->toBeTrue()
        ->and(image('photo.jpg'))->toBe(tardis_image('photo.jpg'))
        ->and(thumbnail('photo.jpg', 'small'))->toBe(tardis_thumbnail('photo.jpg', 'small'));
});

it('resolves image urls through the ImageUrl helper', function () {
    Storage::disk('public')->put('photo.jpg', 'content');

    expect(ImageUrl::make('photo.jpg'))->toBe(Storage::disk('public')->url('photo.jpg'));
});
