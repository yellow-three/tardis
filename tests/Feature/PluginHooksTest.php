<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tardis\Bread\BreadLayoutResolver;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Contracts\Plugins\AuthorizationPlugin;
use Tardis\Contracts\Plugins\Features\Filter\FilterLayouts;
use Tardis\Contracts\Plugins\Features\Filter\FilterMedia;
use Tardis\Contracts\Plugins\GenericPlugin;
use Tardis\Media\MediaManager;
use Tardis\Plugins\PluginManager;

class R59HookPost extends Model
{
    protected $table = 'r59_hook_posts';

    protected $guarded = [];

    public $timestamps = true;
}

class R59MediaFilterPlugin implements FilterMedia, GenericPlugin
{
    /** @var (Closure(Collection): Collection)|null */
    public static ?Closure $filter = null;

    public function name(): string
    {
        return 'Media filter';
    }

    public function description(): string
    {
        return 'fixture';
    }

    public function filterMedia(Collection $items): Collection
    {
        return self::$filter !== null ? (self::$filter)($items) : $items;
    }
}

class R59LayoutFilterPlugin implements FilterLayouts, GenericPlugin
{
    /** @var (Closure(array, string): array)|null */
    public static ?Closure $filter = null;

    public function name(): string
    {
        return 'Layout filter';
    }

    public function description(): string
    {
        return 'fixture';
    }

    public function filterLayouts(array $layout, string $screen): array
    {
        return self::$filter !== null ? (self::$filter)($layout, $screen) : $layout;
    }
}

class R59DependencyPlugin implements GenericPlugin
{
    public function name(): string
    {
        return 'Dependency fixture';
    }

    public function description(): string
    {
        return 'fixture';
    }

    /** @return array<int|string, mixed> */
    public function dependencies(): array
    {
        return ['base', '', 'base', 42, 'theme' => '^2.0', null];
    }
}

class R59AllowAllPlugin implements AuthorizationPlugin
{
    public function name(): string
    {
        return 'Allow all';
    }

    public function can(string $ability, mixed $model = null): bool
    {
        return true;
    }

    public function authorize(string $ability, mixed $model = null): void {}
}

beforeEach(function () {
    R59MediaFilterPlugin::$filter = null;
    R59LayoutFilterPlugin::$filter = null;

    Schema::create('r59_hook_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->text('body')->nullable();
        $table->string('secret')->nullable();
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('r59_hook_posts');
});

function r59BreadSource(array $definition): string
{
    $path = sys_get_temp_dir().'/tardis-r59-'.uniqid();
    app()->instance(JsonBreadSource::class, $source = new JsonBreadSource($path));
    $source->save($definition);

    return $path;
}

test('an enabled FilterMedia plugin filters the library listing', function () {
    config()->set('tardis.media.disk', 'public');
    config()->set('tardis.media.path', 'media');
    Storage::fake('public');
    Storage::disk('public')->put('media/keep.jpg', 'jpeg');
    Storage::disk('public')->put('media/drop.jpg', 'jpeg');

    $plugins = app(PluginManager::class);
    $plugins->register('media-filter', R59MediaFilterPlugin::class);
    $plugins->enable('media-filter');

    R59MediaFilterPlugin::$filter = fn (Collection $items) => $items
        ->reject(fn (array $item) => $item['name'] === 'drop.jpg')
        ->values();

    $names = (new MediaManager)->listFiles()->pluck('name')->all();

    expect($names)->toBe(['keep.jpg']);
});

test('a disabled FilterMedia plugin leaves the library listing alone', function () {
    config()->set('tardis.media.disk', 'public');
    config()->set('tardis.media.path', 'media');
    Storage::fake('public');
    Storage::disk('public')->put('media/keep.jpg', 'jpeg');
    Storage::disk('public')->put('media/drop.jpg', 'jpeg');

    $plugins = app(PluginManager::class);
    $plugins->register('media-filter', R59MediaFilterPlugin::class);
    $plugins->disable('media-filter');

    R59MediaFilterPlugin::$filter = fn (Collection $items) => collect();

    $names = (new MediaManager)->listFiles()->pluck('name')->all();

    expect($names)->toBe(['drop.jpg', 'keep.jpg']);
});

test('the layout resolver passes the screen and applies plugins in order', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    $screens = [];
    R59LayoutFilterPlugin::$filter = function (array $layout, string $screen) use (&$screens): array {
        $screens[] = $screen;

        return array_reverse($layout);
    };

    $bread = [
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'browse' => true],
            ['name' => 'body', 'type' => 'text', 'browse' => true],
        ],
        'layout' => ['list' => ['body', 'title']],
    ];

    $fields = app(BreadLayoutResolver::class)->fields($bread, 'list');

    expect(array_column($fields, 'name'))->toBe(['title', 'body'])
        ->and($screens)->toBe(['list']);
});

test('a plugin cannot reveal a field missing from the definition', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $layout, string $screen): array => ['ghost', 'title'];

    $bread = [
        'fields' => [['name' => 'title', 'type' => 'text', 'browse' => true]],
        'layout' => ['list' => ['title']],
    ];

    expect(array_column(app(BreadLayoutResolver::class)->fields($bread, 'list'), 'name'))->toBe(['title']);
});

test('a plugin may empty a screen without the definition fields coming back', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $layout, string $screen): array => [];

    $bread = [
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'browse' => true],
            ['name' => 'body', 'type' => 'text', 'browse' => true],
        ],
        'layout' => ['list' => ['title', 'body']],
    ];

    expect(app(BreadLayoutResolver::class)->fields($bread, 'list'))->toBe([]);
});

test('a screen with no layout of its own falls back to every field it may show', function () {
    $bread = [
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'browse' => true],
            ['name' => 'secret', 'type' => 'text', 'browse' => false],
        ],
        'layout' => [],
    ];

    expect(array_column(app(BreadLayoutResolver::class)->fields($bread, 'list'), 'name'))->toBe(['title']);
});

test('a name-keyed layout keeps its order and per-column overrides', function () {
    $bread = [
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'browse' => true, 'label' => 'Title'],
            ['name' => 'body', 'type' => 'text', 'browse' => true, 'label' => 'Body'],
        ],
        'layout' => ['list' => ['body' => ['label' => 'Copy'], 'title' => []]],
    ];

    $fields = app(BreadLayoutResolver::class)->fields($bread, 'list');

    expect(array_column($fields, 'name'))->toBe(['body', 'title'])
        ->and($fields[0]['label'])->toBe('Copy')
        ->and($fields[1]['label'])->toBe('Title');
});

test('the list, read, edit and add screens resolve their layout through plugins', function () {
    $breadPath = r59BreadSource([
        'slug' => 'posts',
        'model' => R59HookPost::class,
        'name' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            ['name' => 'body', 'type' => 'text', 'label' => 'Body', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
        ],
        'layout' => [
            'list' => ['body', 'title'],
            'view' => ['body', 'title'],
            'edit' => [['name' => 'Main', 'fields' => ['body', 'title']]],
        ],
    ]);

    $record = R59HookPost::create(['title' => 'Hello', 'body' => 'Copy']);

    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    $seen = [];
    R59LayoutFilterPlugin::$filter = function (array $layout, string $screen) use (&$seen): array {
        $seen[] = $screen;

        return match ($screen) {
            'list', 'read' => ['title'],
            'edit' => [['name' => 'Main', 'fields' => ['title']]],
            'add' => [['name' => 'Main', 'fields' => ['body']]],
            default => $layout,
        };
    };

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'posts'])->instance();
    $read = Livewire::test('tardis::pages.bread.read', ['slug' => 'posts', 'id' => $record->id])->instance();
    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $record->id])->instance();
    $add = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])->instance();

    expect(array_column($index->layoutFields(), 'name'))->toBe(['title'])
        ->and(array_column($read->layoutFields(), 'name'))->toBe(['title'])
        ->and(array_column($edit->formfields(), 'name'))->toBe(['title'])
        ->and(array_column($add->formfields(), 'name'))->toBe(['body'])
        ->and($seen)->toContain('list', 'read', 'edit', 'add');

    File::deleteDirectory($breadPath);
});

test('plugin dependencies are listed, normalised and shown on the plugins page', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('allow-all', R59AllowAllPlugin::class);
    $plugins->enableByDefault('allow-all');
    $plugins->register('base', R59DependencyPlugin::class);
    $plugins->register('child', R59DependencyPlugin::class);

    $info = $plugins->getPluginInfo('child');

    expect($info['dependencies'])->toBe(['base', 'theme']);

    $user = new User;
    $user->forceFill(['id' => 1]);
    $this->actingAs($user);

    Livewire::test('tardis::pages.plugins')
        ->assertSee(__('tardis::plugins.dependencies'))
        ->assertSee('base')
        ->assertSee('theme');
});
