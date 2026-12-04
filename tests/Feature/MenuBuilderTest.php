<?php

declare(strict_types=1);

use Livewire\Livewire;
use Tardis\Menu\MenuManager;
use Tardis\Menu\MenuOverlay;
use Tardis\Plugins\PluginManager;

function freshMenu(): MenuManager
{
    app()->forgetInstance(MenuManager::class);
    $menu = app(MenuManager::class);
    $menu->collectFromPlugins(app(PluginManager::class));

    return $menu;
}

function menuTitles(bool $withHidden = false): array
{
    return freshMenu()->all($withHidden)->pluck('title')->all();
}

/**
 * The sidebar titles a visitor in $locale actually sees, with locale maps and
 * translation keys resolved.
 *
 * @return array<int, string>
 */
function resolvedMenuTitles(string $locale): array
{
    app()->setLocale($locale);

    return freshMenu()->all()->map(fn ($item) => $item->resolvedTitle())->all();
}

test('the overlay is empty until something changes', function () {
    expect(app(MenuOverlay::class)->isEmpty())->toBeTrue();
});

test('a hidden item leaves the sidebar but stays editable', function () {
    $media = __('tardis::menu.media');
    expect(menuTitles())->toContain($media);

    app(MenuOverlay::class)->change('tardis.media.index', ['hidden' => true]);

    expect(menuTitles())->not->toContain($media)
        ->and(menuTitles(withHidden: true))->toContain($media);

    app(MenuOverlay::class)->change('tardis.media.index', ['hidden' => false]);
    expect(menuTitles())->toContain($media)->and(app(MenuOverlay::class)->isEmpty())->toBeTrue();
});

test('an item can be renamed, moved to another section and re-ordered', function () {
    app(MenuOverlay::class)->change('tardis.media.index', ['title' => 'Files', 'section' => 'Library', 'order' => -5]);

    $first = freshMenu()->all()->first();

    expect($first->title)->toBe('Files')->and($first->section)->toBe('Library');
});

test('a custom link appears with its own url and rejects unsafe ones', function () {
    $overlay = app(MenuOverlay::class);
    $id = $overlay->addCustom(['title' => 'Docs', 'url' => 'https://example.test/docs', 'icon' => 'book-open', 'new_tab' => true]);

    $item = freshMenu()->all()->firstWhere('title', 'Docs');

    expect($item)->not->toBeNull()
        ->and($item->href())->toBe('https://example.test/docs')
        ->and($item->newTab)->toBeTrue()
        ->and($item->icon)->toBe('heroicon-o-book-open');

    $overlay->removeCustom($id);
    expect(menuTitles())->not->toContain('Docs');

    foreach (['javascript:alert(1)', 'data:text/html,x', '//evil.test', 'docs'] as $bad) {
        expect(fn () => $overlay->addCustom(['title' => 'X', 'url' => $bad]))->toThrow(InvalidArgumentException::class);
    }
});

test('a custom link can require an ability', function () {
    app(MenuOverlay::class)->addCustom(['title' => 'Secret', 'url' => '/secret', 'permission' => 'see secret']);

    // with no authorization plugin deciding, it is visible; the permission is carried on the item
    expect(freshMenu()->all()->firstWhere('title', 'Secret')->permission)->toBe('see secret');
});

test('an icon name that is not a plain heroicon name falls back', function () {
    app(MenuOverlay::class)->addCustom(['title' => 'Odd', 'url' => '/odd', 'icon' => '"><script>']);

    expect(freshMenu()->all()->firstWhere('title', 'Odd')->icon)->toBe('heroicon-o-link');
});

test('the builder page hides, renames, moves and restores', function () {
    $page = Livewire::test('tardis::pages.menu-builder')
        ->call('toggle', 'tardis.media.index')
        ->call('rename', 'tardis.media.index', 'Files');

    expect(menuTitles())->not->toContain('Files');
    expect(menuTitles(withHidden: true))->toContain('Files');

    $page->call('toggle', 'tardis.media.index');
    $ids = fn () => freshMenu()->all()->map->id()->values()->all();
    $before = $ids();
    $page->call('move', $before[1], -1);

    expect($ids()[0])->toBe($before[1]);

    $page->call('resetMenu');
    expect(app(MenuOverlay::class)->isEmpty())->toBeTrue();
});

test('the builder page adds and removes a link and reports a bad url', function () {
    $page = Livewire::test('tardis::pages.menu-builder')
        ->set('linkTitle', 'Docs')->set('linkUrl', 'javascript:alert(1)')
        ->call('addLink')
        ->assertHasErrors('linkUrl');

    $page->set('linkUrl', '/docs')->call('addLink')->assertHasNoErrors()->assertSet('linkTitle', '');

    expect(menuTitles())->toContain('Docs');

    $id = app(MenuOverlay::class)->custom()[0]['id'];
    $page->call('removeLink', $id);

    expect(menuTitles())->not->toContain('Docs');
});

test('the sidebar entry for the builder is listed', function () {
    expect(menuTitles())->toContain(__('tardis::menu.menu_builder'));
});

test('renaming a translated menu item rewrites only the active locale', function () {
    app(MenuOverlay::class)->change('tardis.media.index', ['title' => ['en' => 'Files', 'tr' => 'Dosyalar']]);

    app()->setLocale('tr');

    Livewire::test('tardis::pages.menu-builder')
        ->call('rename', 'tardis.media.index', 'Belgeler');

    expect(resolvedMenuTitles('tr'))->toContain('Belgeler')
        ->and(resolvedMenuTitles('tr'))->not->toContain('Dosyalar')
        ->and(resolvedMenuTitles('en'))->toContain('Files');
});

test('an overlay title map is trimmed and capped per locale', function () {
    app(MenuOverlay::class)->change('tardis.media.index', ['title' => [
        'en' => '  Files  ',
        'tr' => str_repeat('x', 200),
    ]]);

    $title = app(MenuOverlay::class)->items()['tardis.media.index']['title'];

    expect($title)->toBeArray()
        ->and($title['en'])->toBe('Files')
        ->and($title['tr'])->toHaveLength(120);
});

/** The ids of the top-level sidebar items, in order. */
function topLevelIds(bool $withHidden = false): array
{
    return freshMenu()->all($withHidden)->reject(fn ($item) => $item->isDivider)->map->id()->values()->all();
}

test('an item placed under another one is listed as its child', function () {
    app(MenuOverlay::class)->change('tardis.media.index', ['parent' => 'tardis.dashboard']);

    $menu = freshMenu();
    $dashboard = $menu->all()->first(fn ($item) => $item->id() === 'tardis.dashboard');

    expect(topLevelIds())->not->toContain('tardis.media.index')
        ->and($dashboard->children->map->id()->all())->toBe(['tardis.media.index'])
        ->and($dashboard->children->first()->overlayParent)->toBe('tardis.dashboard');
});

test('children follow their own order', function () {
    $overlay = app(MenuOverlay::class);
    $overlay->change('tardis.media.index', ['parent' => 'tardis.dashboard', 'order' => 20]);
    $overlay->change('tardis.settings.index', ['parent' => 'tardis.dashboard', 'order' => 10]);

    $dashboard = freshMenu()->all()->first(fn ($item) => $item->id() === 'tardis.dashboard');

    expect($dashboard->children->map->id()->all())->toBe(['tardis.settings.index', 'tardis.media.index']);
});

test('a stale menus.json never nests more than one level deep', function () {
    $overlay = app(MenuOverlay::class);
    $overlay->change('tardis.media.index', ['parent' => 'no-such-item']);
    $overlay->change('tardis.settings.index', ['parent' => 'tardis.dashboard']);
    $overlay->change('tardis.plugins.index', ['parent' => 'tardis.settings.index']);
    $overlay->change('tardis.users.index', ['parent' => 'tardis.users.index']);

    $menu = freshMenu();
    $settings = $menu->all()->first(fn ($item) => $item->id() === 'tardis.settings.index');

    // Settings has a child, so it stays where it is instead of going one deeper.
    expect(topLevelIds())->toContain('tardis.media.index', 'tardis.users.index', 'tardis.settings.index')
        ->not->toContain('tardis.plugins.index')
        ->and($settings->children->map->id()->all())->toBe(['tardis.plugins.index'])
        ->and($settings->children->first()->children)->toBeEmpty();
});

test('an item with children of its own is not placed under another one', function () {
    $overlay = app(MenuOverlay::class);
    $overlay->change('tardis.media.index', ['parent' => 'tardis.dashboard']);
    $overlay->change('tardis.dashboard', ['parent' => 'tardis.settings.index']);

    expect(topLevelIds())->toContain('tardis.dashboard')->not->toContain('tardis.media.index');
});

test('a parent the user may not see leaves its children at the top level', function () {
    app(MenuOverlay::class)->change('tardis.dashboard', ['parent' => 'tardis.media.index']);
    app(MenuOverlay::class)->change('tardis.media.index', ['hidden' => true]);

    // Hidden by the overlay: the parent and its children leave the sidebar together.
    expect(topLevelIds())->not->toContain('tardis.dashboard');

    app(MenuOverlay::class)->change('tardis.dashboard', ['parent' => 'custom-gone']);
    expect(topLevelIds())->toContain('tardis.dashboard');
});

test('the parent override is stored, trimmed and cleared', function () {
    $overlay = app(MenuOverlay::class);
    $overlay->change('tardis.media.index', ['parent' => '  tardis.dashboard ']);

    expect($overlay->items()['tardis.media.index']['parent'])->toBe('tardis.dashboard');

    $overlay->change('tardis.media.index', ['parent' => '']);
    expect($overlay->isEmpty())->toBeTrue();
});

test('the sidebar renders a parent with an address as a group that still links to it', function () {
    app(MenuOverlay::class)->change('tardis.media.index', ['parent' => 'tardis.dashboard']);
    app(MenuOverlay::class)->change('tardis.settings.index', ['parent' => 'tardis.dashboard', 'hidden' => true]);

    $html = view('tardis::partials.menu-item', [
        'item' => freshMenu()->all()->first(fn ($item) => $item->id() === 'tardis.dashboard'),
    ])->render();

    expect($html)->toContain('<details')
        ->toContain('href="'.route('tardis.dashboard').'"')
        ->toContain('href="'.route('tardis.media.index').'"')
        ->not->toContain('href="'.route('tardis.settings.index').'"');
});

test('dragging an item into another one nests it at the dropped position', function () {
    $page = Livewire::test('tardis::pages.menu-builder')
        ->call('sortItem', 'tardis.media.index', 0, 'tardis.dashboard')
        ->call('sortItem', 'tardis.settings.index', 0, 'tardis.dashboard');

    $dashboard = collect($page->instance()->rows())->firstWhere('id', 'tardis.dashboard');

    expect(array_column($dashboard['children'], 'id'))->toBe(['tardis.settings.index', 'tardis.media.index'])
        ->and(topLevelIds())->not->toContain('tardis.media.index');

    // Dragged back out, to the top of the menu.
    $page->call('sortItem', 'tardis.media.index', 0, '');

    expect(topLevelIds()[0])->toBe('tardis.media.index')
        ->and(app(MenuOverlay::class)->items()['tardis.media.index'])->not->toHaveKey('parent');
});

test('dragging reorders the top level', function () {
    $before = topLevelIds();
    $last = end($before);

    Livewire::test('tardis::pages.menu-builder')->call('sortItem', $last, 1, '');

    expect(topLevelIds()[1])->toBe($last)->and(count(topLevelIds()))->toBe(count($before));
});

test('the builder refuses to nest more than one level deep', function () {
    Livewire::test('tardis::pages.menu-builder')
        ->call('sortItem', 'tardis.media.index', 0, 'tardis.dashboard')
        // under a child
        ->call('sortItem', 'tardis.settings.index', 0, 'tardis.media.index')
        // a parent under another item
        ->call('sortItem', 'tardis.dashboard', 0, 'tardis.users.index')
        // under itself and under something unknown
        ->call('sortItem', 'tardis.users.index', 0, 'tardis.users.index')
        ->call('sortItem', 'tardis.users.index', 0, 'nope');

    $items = app(MenuOverlay::class)->items();

    expect($items['tardis.settings.index']['parent'] ?? null)->toBeNull()
        ->and($items['tardis.dashboard']['parent'] ?? null)->toBeNull()
        ->and($items['tardis.users.index']['parent'] ?? null)->toBeNull()
        ->and(topLevelIds())->toContain('tardis.settings.index', 'tardis.dashboard', 'tardis.users.index');
});

test('the parent picker and the arrow buttons work without dragging', function () {
    $page = Livewire::test('tardis::pages.menu-builder')
        ->call('setParent', 'tardis.media.index', 'tardis.dashboard')
        ->call('setParent', 'tardis.settings.index', 'tardis.dashboard');

    $children = fn () => array_column(collect($page->instance()->rows())->firstWhere('id', 'tardis.dashboard')['children'], 'id');

    // A newly placed child goes last.
    expect($children())->toBe(['tardis.media.index', 'tardis.settings.index']);

    $page->call('move', 'tardis.settings.index', -1);
    expect($children())->toBe(['tardis.settings.index', 'tardis.media.index']);

    $page->call('setParent', 'tardis.settings.index', '');
    expect($children())->toBe(['tardis.media.index'])->and(topLevelIds())->toContain('tardis.settings.index');
});

test('the builder page shows the drag handles and the parent picker', function () {
    app(MenuOverlay::class)->change('tardis.media.index', ['parent' => 'tardis.dashboard']);

    Livewire::test('tardis::pages.menu-builder')
        ->assertSeeHtml('wire:sort="sortItem"')
        ->assertSeeHtml('wire:sort:group-id="tardis.dashboard"')
        ->assertSeeHtml('wire:sort:handle')
        ->assertSee(__('tardis::menu_builder.parent'));
});
