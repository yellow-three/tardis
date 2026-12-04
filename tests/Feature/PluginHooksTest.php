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
    /** @var (Closure(array, string, string): array)|null */
    public static ?Closure $filter = null;

    public function name(): string
    {
        return 'Layout filter';
    }

    public function description(): string
    {
        return 'fixture';
    }

    public function filterLayout(array $fields, string $slug, string $screen): array
    {
        return self::$filter !== null ? (self::$filter)($fields, $slug, $screen) : $fields;
    }
}

class R59SecondLayoutFilterPlugin implements FilterLayouts, GenericPlugin
{
    /** @var (Closure(array, string, string): array)|null */
    public static ?Closure $filter = null;

    public function name(): string
    {
        return 'Second layout filter';
    }

    public function description(): string
    {
        return 'fixture';
    }

    public function filterLayout(array $fields, string $slug, string $screen): array
    {
        return self::$filter !== null ? (self::$filter)($fields, $slug, $screen) : $fields;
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
        return ['base', 'off', '', 'base', 42, 'theme' => '^2.0', null];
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
    R59SecondLayoutFilterPlugin::$filter = null;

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

/** The field names of a screen's resolved list, in order. */
function r59Names(array $fields): array
{
    return array_column($fields, 'name');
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

test('the layout resolver passes the slug and screen and runs plugins in order', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('first', R59LayoutFilterPlugin::class);
    $plugins->register('second', R59SecondLayoutFilterPlugin::class);
    $plugins->enable('first');
    $plugins->enable('second');

    $calls = [];
    R59LayoutFilterPlugin::$filter = function (array $fields, string $slug, string $screen) use (&$calls): array {
        $calls[] = 'first:'.$slug.':'.$screen;

        return $fields;
    };
    R59SecondLayoutFilterPlugin::$filter = function (array $fields, string $slug, string $screen) use (&$calls): array {
        $calls[] = 'second:'.$slug.':'.$screen;

        return array_reverse($fields);
    };

    $fields = [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'body', 'type' => 'text'],
    ];

    $result = app(BreadLayoutResolver::class)->filter($fields, 'posts', 'list');

    expect(r59Names($result))->toBe(['body', 'title'])
        ->and($calls)->toBe(['first:posts:list', 'second:posts:list']);
});

test('a plugin cannot add a field the screen did not pass in', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $fields, string $slug, string $screen): array => [
        ['name' => 'ghost', 'type' => 'text'],
        ['name' => 'title', 'type' => 'text'],
    ];

    $fields = [['name' => 'title', 'type' => 'text']];

    expect(r59Names(app(BreadLayoutResolver::class)->filter($fields, 'posts', 'list')))->toBe(['title']);
});

test('a plugin may empty a screen', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $fields, string $slug, string $screen): array => [];

    $fields = [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'body', 'type' => 'text'],
    ];

    expect(app(BreadLayoutResolver::class)->filter($fields, 'posts', 'list'))->toBe([]);
});

test('with no plugin the resolver returns exactly the list the screen built', function () {
    $fields = [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'ghost', 'type' => 'text'],
        ['name' => 'title', 'type' => 'text'],
    ];

    expect(app(BreadLayoutResolver::class)->filter($fields, 'posts', 'list'))->toBe($fields);
});

test('a plugin merge keeps the original name and type', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $fields, string $slug, string $screen): array => [
        ['name' => 'title', 'type' => 'number', 'label' => 'Headline'],
        'body',
    ];

    $fields = [
        ['name' => 'title', 'type' => 'text', 'label' => 'Title'],
        ['name' => 'body', 'type' => 'text', 'label' => 'Body'],
    ];

    $result = app(BreadLayoutResolver::class)->filter($fields, 'posts', 'list');

    expect($result[0]['name'])->toBe('title')
        ->and($result[0]['type'])->toBe('text')
        ->and($result[0]['label'])->toBe('Headline')
        ->and($result[1])->toBe($fields[1]);
});

test('a nameless entry passes through when the plugin leaves it in place', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $fields, string $slug, string $screen): array => array_reverse($fields);

    $fields = [
        ['name' => 'title', 'type' => 'text'],
        ['label' => 'separator'],
    ];

    $result = app(BreadLayoutResolver::class)->filter($fields, 'posts', 'list');

    expect($result[0])->toBe(['label' => 'separator'])
        ->and(r59Names($result))->toBe(['title']);
});

test('the list, read, edit and add screens resolve their fields through plugins', function () {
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
    R59LayoutFilterPlugin::$filter = function (array $fields, string $slug, string $screen) use (&$seen): array {
        $seen[$screen] = $slug;
        $wanted = $screen === 'add' ? 'body' : 'title';

        return array_values(array_filter($fields, fn (array $field) => ($field['name'] ?? null) === $wanted));
    };

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'posts'])->instance();
    $read = Livewire::test('tardis::pages.bread.read', ['slug' => 'posts', 'id' => $record->id])->instance();
    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $record->id])->instance();
    $add = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])->instance();

    expect(r59Names($index->layoutFields()))->toBe(['title'])
        ->and(r59Names($read->layoutFields()))->toBe(['title'])
        ->and(r59Names($edit->formfields()))->toBe(['title'])
        ->and(r59Names($add->formfields()))->toBe(['body'])
        ->and(array_keys($seen))->toContain('list', 'read', 'edit', 'add')
        ->and(array_unique(array_values($seen)))->toBe(['posts']);

    File::deleteDirectory($breadPath);
});

test('without a plugin each screen keeps the field list master built', function () {
    $breadPath = r59BreadSource([
        'slug' => 'posts',
        'model' => R59HookPost::class,
        'name' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            ['name' => 'body', 'type' => 'text', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true],
            ['name' => 'secret', 'type' => 'text', 'browse' => false, 'read' => false, 'edit' => true, 'add' => true],
        ],
        'layout' => [
            'list' => ['body', 'title'],
            'view' => ['title', 'body'],
            'edit' => [['name' => 'Main', 'fields' => ['body']]],
        ],
    ]);

    $record = R59HookPost::create(['title' => 'Hello', 'body' => 'Copy']);

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'posts'])->instance();
    $read = Livewire::test('tardis::pages.bread.read', ['slug' => 'posts', 'id' => $record->id])->instance();
    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $record->id])->instance();
    $add = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])->instance();

    expect(r59Names($index->layoutFields()))->toBe(['body', 'title'])
        ->and(r59Names($read->layoutFields()))->toBe(['title', 'body'])
        // The form keeps every editable field in definition order; the edit
        // tabs in the layout do not decide what the form shows.
        ->and(r59Names($edit->formfields()))->toBe(['title', 'body', 'secret'])
        ->and(r59Names($add->formfields()))->toBe(['title', 'body', 'secret']);

    File::deleteDirectory($breadPath);
});

test('the list screen keeps a layout entry no visible field backs', function () {
    $breadPath = r59BreadSource([
        'slug' => 'posts',
        'model' => R59HookPost::class,
        'name' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'browse' => true],
        ],
        'layout' => [
            'list' => [['name' => 'ghost', 'type' => 'text', 'label' => 'Ghost']],
        ],
    ]);

    $index = Livewire::test('tardis::pages.bread.index', ['slug' => 'posts'])->instance();

    expect(r59Names($index->layoutFields()))->toBe(['ghost']);

    File::deleteDirectory($breadPath);
});

test('a plugin may remove a required field and the record still saves without it', function () {
    $breadPath = r59BreadSource([
        'slug' => 'posts',
        'model' => R59HookPost::class,
        'name' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'validation' => ['required'], 'edit' => true],
            ['name' => 'body', 'type' => 'text', 'edit' => true],
        ],
        'layout' => [
            'edit' => [['name' => 'Main', 'fields' => ['title', 'body']]],
        ],
    ]);

    $record = R59HookPost::create(['title' => 'Original', 'body' => 'Old']);

    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $fields, string $slug, string $screen): array => $screen === 'edit'
        ? array_values(array_filter($fields, fn (array $field) => ($field['name'] ?? null) !== 'title'))
        : $fields;

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $record->id])
        ->set('form.body', 'New')
        ->call('save')
        ->assertHasNoErrors();

    $record->refresh();

    expect($record->title)->toBe('Original')
        ->and($record->body)->toBe('New');

    File::deleteDirectory($breadPath);
});

test('a plugin that reorders the fields changes the render order', function () {
    $breadPath = r59BreadSource([
        'slug' => 'posts',
        'model' => R59HookPost::class,
        'name' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'edit' => true],
            ['name' => 'body', 'type' => 'text', 'edit' => true],
        ],
        'layout' => [],
    ]);

    $record = R59HookPost::create(['title' => 'Hello', 'body' => 'Copy']);

    $plugins = app(PluginManager::class);
    $plugins->register('layout-filter', R59LayoutFilterPlugin::class);
    $plugins->enable('layout-filter');

    R59LayoutFilterPlugin::$filter = fn (array $fields, string $slug, string $screen): array => array_reverse($fields);

    $edit = Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $record->id])->instance();

    expect(r59Names($edit->formfields()))->toBe(['body', 'title']);

    File::deleteDirectory($breadPath);
});

test('plugin dependencies are listed with a computed status and shown as text', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('allow-all', R59AllowAllPlugin::class);
    $plugins->enableByDefault('allow-all');
    $plugins->register('base', R59DependencyPlugin::class);
    $plugins->enable('base');
    $plugins->register('off', R59DependencyPlugin::class);
    $plugins->register('child', R59DependencyPlugin::class);

    $info = $plugins->getPluginInfo('child');

    expect($info['dependencies'])->toBe([
        ['name' => 'base', 'status' => 'enabled'],
        ['name' => 'off', 'status' => 'disabled'],
        ['name' => 'theme', 'status' => 'missing'],
    ]);

    $user = new User;
    $user->forceFill(['id' => 1]);
    $this->actingAs($user);

    Livewire::test('tardis::pages.plugins')
        ->assertSee(__('tardis::plugins.dependencies'))
        ->assertSee('base (enabled)')
        ->assertSee('off (disabled)')
        ->assertSee('theme (missing)');
});
