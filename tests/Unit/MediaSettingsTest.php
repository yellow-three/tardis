<?php

declare(strict_types=1);

use Tardis\Media\MediaSettings;
use Tardis\Settings\SettingsManager;

function mediaSettings(array $values = [], array $config = []): MediaSettings
{
    config()->set(array_merge([
        'tardis.media.allowed_mimes' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'],
        'tardis.media.max_file_size' => 10240,
        'tardis.media.disk' => 'public',
        'tardis.media.path' => 'media',
        'filesystems.disks' => [
            'local' => ['driver' => 'local'],
            'public' => ['driver' => 'local'],
        ],
    ], $config));

    $settings = Mockery::mock(SettingsManager::class);
    $settings->shouldReceive('customized')->andReturnUsing(function (string $key) use ($values) {
        return array_key_exists($key, $values) ? $values[$key] : null;
    });

    return new MediaSettings($settings);
}

test('an extension allowed by the setting but not by config is not allowed', function () {
    $media = mediaSettings([
        'media.allowed-extensions' => ['jpg', 'png', 'svg'],
    ]);

    expect($media->allowedExtensions())->toBe(['jpg', 'png']);
});

test('a max file size larger than config is capped to config', function () {
    $media = mediaSettings([
        'media.max-file-size' => 999,
    ], [
        'tardis.media.max_file_size' => 10240,
    ]);

    expect($media->maxFileSizeKb())->toBe(10240);
});

test('an unknown disk falls back to config', function () {
    $media = mediaSettings([
        'media.disk' => 's3',
    ], [
        'tardis.media.disk' => 'public',
        'filesystems.disks' => [
            'local' => ['driver' => 'local'],
            'public' => ['driver' => 'local'],
        ],
    ]);

    expect($media->disk())->toBe('public');
});

test('invalid media paths are ignored', function (string $value) {
    $media = mediaSettings([
        'media.path' => $value,
    ], [
        'tardis.media.path' => 'media',
    ]);

    expect($media->path())->toBe('media');
})->with([
    '../x',
    '/abs',
    'a\\b',
]);

test('slash media path falls back to config path', function () {
    $media = mediaSettings([
        'media.path' => '/',
    ], [
        'tardis.media.path' => 'media',
    ]);

    expect($media->path())->toBe('media');
});

test('a normal media path is accepted', function () {
    $media = mediaSettings([
        'media.path' => 'uploads/library/',
    ], [
        'tardis.media.path' => 'media',
    ]);

    expect($media->path())->toBe('uploads/library');
});

test('the shipped preset values keep the config limits, disk and path', function () {
    config()->set('tardis.media.allowed_mimes', ['jpg', 'png', 'zip']);
    config()->set('tardis.media.disk', 'media-disk');
    config()->set('filesystems.disks.media-disk', ['driver' => 'local', 'root' => sys_get_temp_dir()]);

    // A real manager with nothing saved serves the preset (public disk, svg
    // in the list, no zip): none of it may narrow or move the library.
    $media = new MediaSettings(app(SettingsManager::class));

    expect($media->allowedExtensions())->toBe(['jpg', 'png', 'zip'])
        ->and($media->disk())->toBe('media-disk')
        ->and($media->path())->toBe(trim((string) config('tardis.media.path', 'media'), '/'));
});
