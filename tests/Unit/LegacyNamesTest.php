<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tardis\Menu\MenuItem;
use Tardis\Menu\MenuOverlay;
use Tardis\Plugins\PluginManager;
use Tardis\Support\LegacyNames;
use Tardis\TardisManager;
use Tardis\TardisServiceProvider;

test('every pre-0.2 class name still resolves to its new class', function () {
    foreach (LegacyNames::MAP as $old => $new) {
        expect(class_exists($old))->toBeTrue("{$old} does not resolve")
            ->and(new ReflectionClass($old))->name->toBe($new);
    }
});

test('an old manager name resolves to the same container instance', function () {
    expect(app('Tardis\Manager\PluginManager'))->toBe(app(PluginManager::class))
        ->and(app('Tardis\Tardis'))->toBe(app(TardisManager::class))
        ->and(app('tardis'))->toBe(app(TardisManager::class));
});

test('the old Classes and Manager folders stay empty', function () {
    expect(is_dir(__DIR__.'/../../src/Classes'))->toBeFalse()
        ->and(is_dir(__DIR__.'/../../src/Manager'))->toBeFalse();
});

test('no concrete class shares its short name with a contract', function () {
    $contracts = collect(File::allFiles(__DIR__.'/../../src/Contracts'))->map(fn ($f) => $f->getFilenameWithoutExtension())->all();
    $concrete = collect(File::allFiles(__DIR__.'/../../src'))
        ->reject(fn ($f) => str_contains($f->getRealPath(), '/src/Contracts/'))
        ->map(fn ($f) => $f->getFilenameWithoutExtension())
        ->all();

    expect(array_values(array_intersect($contracts, $concrete)))->toBe([]);
});

test('the pre-0.2 command names still run the renamed commands', function () {
    $commands = Artisan::all();

    foreach (['tardis:make-bread' => 'tardis:make:bread', 'tardis:make-model' => 'tardis:make:model', 'tardis:make-plugin' => 'tardis:make:plugin', 'tardis:bread:migrate' => 'tardis:bread:import-legacy'] as $old => $new) {
        expect($commands[$old] ?? null)->toBe($commands[$new]);
    }
});

test('a menu item or overlay entry saved under an old route name keeps working', function () {
    expect((new MenuItem('Media'))->route('tardis.media')->id())->toBe('tardis.media.index')
        ->and(LegacyNames::menuId('tardis.bread.read:posts'))->toBe('tardis.bread.show:posts')
        ->and(LegacyNames::menuId('custom-link'))->toBe('custom-link');

    $path = sys_get_temp_dir().'/tardis-menus-'.uniqid().'.json';
    file_put_contents($path, json_encode(['items' => ['tardis.media' => ['hidden' => true]], 'custom' => []]));

    try {
        expect((new MenuOverlay($path))->items())->toBe(['tardis.media.index' => ['hidden' => true]]);
    } finally {
        @unlink($path);
    }
});

test('the old names are deprecated until 2.0, not a 0.x release that will never come', function () {
    expect(LegacyNames::REMOVED_IN)->toBe('2.0')
        ->and(LegacyNames::deprecation('Tardis\Tardis', TardisManager::class))
        ->toBe('Tardis\Tardis is deprecated, use Tardis\TardisManager instead (removed in Tardis 2.0).');
});

test('a published pre-0.2 config file is deprecated until 2.0', function () {
    config()->set('tardis-icons', ['default' => 'heroicon-o-star']);
    $messages = [];
    set_error_handler(function (int $level, string $message) use (&$messages): bool {
        $messages[] = $message;

        return true;
    }, E_USER_DEPRECATED);

    try {
        $provider = app()->getProvider(TardisServiceProvider::class);
        (new ReflectionMethod($provider, 'mergeLegacyConfig'))->invoke($provider);
    } finally {
        restore_error_handler();
    }

    expect($messages)->toBe(['config/tardis-icons.php is deprecated, move its keys to "tardis.icons" in config/tardis.php (removed in Tardis 2.0).']);
});

test('no shipped code or upgrade guide still promises removal in 0.3', function () {
    $files = collect(File::allFiles(__DIR__.'/../../src'))->map->getRealPath()
        ->push(realpath(__DIR__.'/../../UPGRADE.md'));

    $offenders = $files->filter(fn (string $path) => preg_match('/(until|in|removed in Tardis) 0\.3\b/', (string) file_get_contents($path)))->values()->all();

    expect($offenders)->toBe([]);
});
