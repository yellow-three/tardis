<?php

declare(strict_types=1);

namespace Tardis\Media;

use Tardis\Settings\SettingsManager;

/**
 * Resolves the media settings against config. A setting may only narrow what
 * config allows, never widen it, and a missing or invalid setting falls back
 * to the config value so behaviour stays exactly as before.
 */
class MediaSettings
{
    public function __construct(protected SettingsManager $settings) {}

    /**
     * Extensions uploads may have: the intersection of the configured setting
     * and tardis.media.allowed_mimes (lower-cased, no dots). An empty
     * intersection or a missing setting means the config list.
     *
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        $config = $this->normalizeExtensions((array) config('tardis.media.allowed_mimes', []));

        $value = $this->get('allowed-extensions');
        if (! is_array($value) || $value === []) {
            return $config;
        }

        $wanted = $this->normalizeExtensions($value);
        $allowed = array_values(array_intersect($wanted, $config));

        return $allowed === [] ? $config : $allowed;
    }

    /**
     * Maximum upload size in KB: the setting (given in MB) may only lower the
     * config limit, never raise it.
     */
    public function maxFileSizeKb(): int
    {
        $config = (int) config('tardis.media.max_file_size', 10240);
        $value = $this->get('max-file-size');

        if (! is_numeric($value)) {
            return $config;
        }

        $kb = (int) round((float) $value * 1024);

        return $kb > 0 ? min($kb, $config) : $config;
    }

    /**
     * The storage disk, honoured only when it is defined in filesystems.disks.
     */
    public function disk(): string
    {
        $config = (string) config('tardis.media.disk', 'public');
        $value = $this->get('disk');

        if (! is_string($value) || $value === '') {
            return $config;
        }

        $disks = config('filesystems.disks', []);

        return is_array($disks) && array_key_exists($value, $disks) ? $value : $config;
    }

    /**
     * The library's base folder on the disk. A missing, empty or "/" value, or
     * anything that could escape the folder (.., backslashes, absolute paths),
     * falls back to the config path.
     */
    public function path(): string
    {
        $config = $this->normalizeConfigPath((string) config('tardis.media.path', 'media'));
        $value = $this->get('path');

        if (! is_string($value)) {
            return $config;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed === '/') {
            return $config;
        }

        if (str_contains($trimmed, '\\') || str_contains($trimmed, "\0")) {
            return $config;
        }

        // Absolute paths are not allowed (a leading slash beyond the lone "/"
        // handled above, or a Windows drive letter).
        if (str_starts_with($trimmed, '/') || preg_match('/^[A-Za-z]:/', $trimmed) === 1) {
            return $config;
        }

        $segments = explode('/', trim($trimmed, '/'));

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return $config;
            }
        }

        $path = implode('/', $segments);

        return $path === '' ? $config : $path;
    }

    protected function get(string $key): mixed
    {
        try {
            return $this->settings->customized('media.'.$key);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<mixed>  $extensions
     * @return list<string>
     */
    protected function normalizeExtensions(array $extensions): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($extension) => strtolower(ltrim(trim((string) $extension), '.')),
            $extensions,
        ), fn (string $extension) => $extension !== '')));
    }

    protected function normalizeConfigPath(string $path): string
    {
        $path = trim(trim($path), '/');

        return $path === '' ? 'media' : $path;
    }
}
