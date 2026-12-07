<?php

declare(strict_types=1);

use Tardis\Settings\Setting;
use Tardis\Settings\SettingsManager;
use Tardis\Support\UserPreferences;
use Tardis\Theme\Theme;
use Tardis\Theme\ThemeManager;
use Tardis\Theme\ThemePreference;

function themePreferenceWithSettings(array $items): ThemePreference
{
    $settings = Mockery::mock(SettingsManager::class);
    $settings->shouldReceive('all')->andReturn(collect(array_map(fn (array $item) => new Setting($item), $items)));
    $lookup = function (string $key) use ($items) {
        foreach ($items as $item) {
            $full = ! empty($item['group']) ? $item['group'].'.'.($item['key'] ?? '') : (string) ($item['key'] ?? '');
            if ($full === $key) {
                return $item['value'] ?? null;
            }
        }

        return null;
    };
    $settings->shouldReceive('get')->andReturnUsing($lookup);
    $settings->shouldReceive('customized')->andReturnUsing($lookup);

    $themes = Mockery::mock(ThemeManager::class);
    $themes->shouldReceive('find')->andReturnUsing(function (string $name) {
        $defs = [
            'tardis-light' => ['name' => 'tardis-light', 'scheme' => 'light', 'colors' => ['primary' => '#000000', 'base-100' => '#ffffff', 'base-content' => '#111111']],
            'tardis-dark' => ['name' => 'tardis-dark', 'scheme' => 'dark', 'colors' => ['primary' => '#000000', 'base-100' => '#111111', 'base-content' => '#eeeeee']],
            'nord' => ['name' => 'nord', 'scheme' => 'light', 'colors' => ['primary' => '#000000', 'base-100' => '#ffffff', 'base-content' => '#111111']],
        ];

        return isset($defs[$name]) ? Theme::fromArray($defs[$name]) : null;
    });

    $preferences = Mockery::mock(UserPreferences::class);
    $preferences->shouldReceive('get')->andReturn([]);

    return new ThemePreference($themes, $preferences, $settings);
}

test('admin.dark-mode is used as mode fallback when appearance.mode is missing', function () {
    $preference = themePreferenceWithSettings([
        ['group' => 'admin', 'key' => 'dark-mode', 'type' => 'toggle', 'value' => false],
        ['group' => 'admin', 'key' => 'theme', 'type' => 'select', 'value' => 'dark'],
        ['group' => 'appearance', 'key' => 'theme_light', 'type' => 'select', 'value' => 'tardis-light'],
        ['group' => 'appearance', 'key' => 'theme_dark', 'type' => 'select', 'value' => 'tardis-dark'],
    ]);

    expect($preference->resolve(null)['mode'])->toBe('light');
});

test('admin.dark-mode true resolves to dark mode when appearance.mode is missing', function () {
    $preference = themePreferenceWithSettings([
        ['group' => 'admin', 'key' => 'dark-mode', 'type' => 'toggle', 'value' => true],
        ['group' => 'appearance', 'key' => 'theme_light', 'type' => 'select', 'value' => 'tardis-light'],
        ['group' => 'appearance', 'key' => 'theme_dark', 'type' => 'select', 'value' => 'tardis-dark'],
    ]);

    expect($preference->resolve(null)['mode'])->toBe('dark');
});

test('appearance.mode present means admin.dark-mode is ignored', function () {
    $preference = themePreferenceWithSettings([
        ['group' => 'appearance', 'key' => 'mode', 'type' => 'select', 'value' => 'light'],
        ['group' => 'admin', 'key' => 'dark-mode', 'type' => 'toggle', 'value' => true],
        ['group' => 'appearance', 'key' => 'theme_light', 'type' => 'select', 'value' => 'tardis-light'],
        ['group' => 'appearance', 'key' => 'theme_dark', 'type' => 'select', 'value' => 'tardis-dark'],
    ]);

    expect($preference->resolve(null)['mode'])->toBe('light');
});

test('admin.theme is ignored when appearance.theme_dark is present', function () {
    $preference = themePreferenceWithSettings([
        ['group' => 'appearance', 'key' => 'mode', 'type' => 'select', 'value' => 'dark'],
        ['group' => 'appearance', 'key' => 'theme_light', 'type' => 'select', 'value' => 'tardis-light'],
        ['group' => 'appearance', 'key' => 'theme_dark', 'type' => 'select', 'value' => 'tardis-dark'],
        ['group' => 'admin', 'key' => 'theme', 'type' => 'select', 'value' => 'nord'],
    ]);

    expect($preference->resolve(null)['dark'])->toBe('tardis-dark');
});

test('admin.theme is used as dark theme fallback when appearance.theme_dark is missing and name is valid', function () {
    $preference = themePreferenceWithSettings([
        ['group' => 'appearance', 'key' => 'mode', 'type' => 'select', 'value' => 'dark'],
        ['group' => 'appearance', 'key' => 'theme_light', 'type' => 'select', 'value' => 'tardis-light'],
        ['group' => 'admin', 'key' => 'theme', 'type' => 'select', 'value' => 'tardis-dark'],
    ]);

    expect($preference->resolve(null)['dark'])->toBe('tardis-dark');
});

test('invalid admin.theme is ignored', function () {
    $preference = themePreferenceWithSettings([
        ['group' => 'appearance', 'key' => 'mode', 'type' => 'select', 'value' => 'dark'],
        ['group' => 'appearance', 'key' => 'theme_light', 'type' => 'select', 'value' => 'tardis-light'],
        ['group' => 'admin', 'key' => 'theme', 'type' => 'select', 'value' => 'nope-not-a-theme'],
    ]);

    expect($preference->resolve(null)['dark'])->toBe('tardis-dark');
});
