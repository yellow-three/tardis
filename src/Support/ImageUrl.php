<?php

declare(strict_types=1);

namespace Tardis\Support;

use Illuminate\Support\Facades\Storage;
use Tardis\Formfields\Types\ImageField;
use Tardis\Media\MediaSettings;

/**
 * Resolves a stored image path to a public URL. Used by the front-end image
 * helpers; never touches the filesystem beyond the thumbnail existence check.
 */
final class ImageUrl
{
    public static function make(mixed $path, ?string $default = null, ?string $disk = null): ?string
    {
        $path = self::normalize($path);

        if ($path === null) {
            return $default;
        }

        if (self::isDirectUrl($path)) {
            return $path;
        }

        return Storage::disk(self::disk($disk))->url($path);
    }

    public static function thumbnail(mixed $path, string $name, ?string $default = null, ?string $disk = null): ?string
    {
        $path = self::normalize($path);

        if ($path === null) {
            return $default;
        }

        if (self::isDirectUrl($path)) {
            return $path;
        }

        $disk = self::disk($disk);
        $storage = Storage::disk($disk);
        $thumbnail = ImageField::thumbnailPath($path, $name);

        return $storage->url($storage->exists($thumbnail) ? $thumbnail : $path);
    }

    private static function normalize(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = self::firstNonEmptyString($value);
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<mixed>  $values
     */
    private static function firstNonEmptyString(array $values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    private static function isDirectUrl(string $path): bool
    {
        return str_starts_with($path, 'http://')
            || str_starts_with($path, 'https://')
            || str_starts_with($path, '//')
            || str_starts_with($path, '/');
    }

    private static function disk(?string $disk): string
    {
        if ($disk !== null) {
            return $disk;
        }

        try {
            return app(MediaSettings::class)->disk();
        } catch (\Throwable) {
            return (string) config('tardis.media.disk', 'public');
        }
    }
}
