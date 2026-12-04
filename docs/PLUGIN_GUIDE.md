# Plugin Guide

Tardis plugins can register menu items, provide settings, and participate in the admin shell without hardcoding one-off route logic.

## 1. Create a plugin

You can scaffold a plugin with the built-in command:

```bash
php artisan tardis:make:plugin blog --with-menu --with-settings
```

This creates a package under `packages/Tardis/Blog` (change it with `--package-dir`, and pass `--namespace` to avoid the default `Tardis\Blog`) containing a service provider, the plugin class, config, a routes file, a starter page and optional model/migration. Follow the three steps the command prints to require the package from your application.

## 2. Implement the plugin contract

```php
<?php

namespace App\Plugins;

use Tardis\Menu\MenuItem;
use Tardis\Contracts\Plugins\Features\Provider\MenuItems;
use Tardis\Contracts\Plugins\GenericPlugin;

class BlogPlugin implements GenericPlugin, MenuItems
{
    public function name(): string
    {
        return 'Blog';
    }

    public function description(): string
    {
        return 'Blog management plugin for Tardis.';
    }

    public function provideMenuItems(): array
    {
        return [
            (new MenuItem('Posts', 'heroicon-o-document-text'))
                ->route('tardis.blog.posts')
                ->section('Management')
                ->order(75),
        ];
    }
}
```

## 3. Register and enable it

A plugin only contributes anything while it is **enabled**. Register it in a service provider's `boot()` and mark it enabled by default:

```php
<?php

use App\Plugins\BlogPlugin;
use Tardis\Plugins\PluginManager;

public function boot(PluginManager $plugins): void
{
    $plugins->register('blog', BlogPlugin::class);
    $plugins->enableByDefault('blog');
}
```

`enableByDefault()` respects a disable made on the admin Plugins page (stored in `storage/tardis/plugins.json`, so a `cache:clear` does not undo it), so the plugin stays off across requests until someone enables it there. Do not call `enable()` from a provider: that is the explicit user action and would clear the stored disable on every request. The generated service provider already does both calls.

## 4. Add a route

```php
<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'tardis.admin'])
    ->prefix(config('tardis.admin.prefix', 'admin'))
    ->name('tardis.')
    ->group(function () {
        Route::livewire('/blog/posts', 'tardis-blog::pages.admin.posts')->name('blog.posts');
    });
```

The generated provider registers a Livewire namespace for the plugin (`tardis-blog`), so pages live in the plugin's own `resources/views/pages/admin/` rather than in the `tardis::` namespace.

> **Plugin routes are not swallowed by BREAD routes.** Tardis registers no catch-all `/{slug}` route: BREAD routes are constrained to the slugs that actually have a definition — and match nothing at all when there are none — so `/admin/blog/posts` stays yours no matter when the plugin loads. See [docs/constraints.md](constraints.md) for the full routing rules.
>
> **One caveat:** don't give a BREAD the same slug as your plugin's top-level path segment. `ReservedSlugs` covers only the package's own segments (`settings`, `users`, `bread`, …), so a BREAD with slug `blog` is allowed and its `/{slug}/{id}` route would match `/admin/blog/posts` as slug `blog`, id `posts`. BREAD routes are registered before plugin routes, so it wins. Give the BREAD a distinct slug (`posts`) instead.

Authentication and authorization plugins are **locked**: they guard the panel, so the Plugins page shows "Required" instead of a Disable button and `PluginManager::disable()` throws for them.

## Themes, assets and events

- **Theme plugins** implement `ThemePlugin` and return CSS custom properties from `getTheme()` (`['--color-primary' => 'oklch(45% 0.2 260)']`). Names must be `--custom-properties` and values may only hold colour/length/number characters; Tardis writes the `:root` rule itself.
- **Extra files:** call `Tardis::addCss()` / `Tardis::addJs()` with a URL or an `Asset` from your provider's `boot()`.
- **Plugin assets, routes and a settings screen:** see [docs/JS.md](JS.md) (`Asset::file()`, `window.Tardis`, `Provider\Routes`, `SettingsComponent`, `tardis:make:plugin --with-assets`).
- **Hooks:** listen to `BreadSaved`, `BreadRecordCreated|Updated|Deleted` and `tardis.page` instead of patching core code.
- **Authentication plugins** implement `attempt(array $credentials, bool $remember): bool`; register after the built-in plugin and yours is used.

## Charts and notifications

A dashboard chart is a widget with data:

```php
use Tardis\Dashboard\ChartWidget;

class SignupsChart extends ChartWidget
{
    public function type(): string { return 'line'; }          // line, bar, doughnut
    public function labels(): array { return ['Mon', 'Tue', 'Wed']; }
    public function datasets(): array { return [['label' => 'Sign-ups', 'data' => [3, 7, 4]]]; }
}

// in provideWidgets():
return [(new SignupsChart('Sign-ups'))->key('signups')->width(6)->permission('browse users')];
```

Tell users something happened with `Tardis::notify($user, 'Export ready', url: route('...'))`, or the `tardis` notification channel (`via()` → `['tardis']`, `toTardis()` → `['title' => …, 'body' => …, 'url' => …, 'level' => 'info|success|warning|error']`).

## Filters and dependencies

Filters change something the panel already shows. Only enabled plugins run, and one plugin's result is passed to the next. They are presentation hooks, not access control: the page's authorization check still runs first, and a filter cannot grant access to a hidden field or a media path.

- **`FilterMenuItems`** — `filterMenuItems(Collection $items): Collection`, called from `MenuManager`.
- **`FilterWidgets`** — `filterWidgets(Collection $widgets): Collection`, called from `WidgetManager`.
- **`FilterMedia`** — `filterMedia(Collection $items): Collection`, called from `MediaManager::listFiles()`, so the media browser and every media picker see the same filtered list. Each item carries `type`, `name`, `path`, `relative_path`, `size`, `url` and `last_modified`.
- **`FilterLayouts`** — `filterLayout(array $fields, string $slug, string $screen): array`, called by `BreadLayoutResolver` for the BREAD `list`, `read`, `edit` and `add` screens. `$fields` is the ordered list of field arrays the screen is about to show, `$slug` names the BREAD, and `$screen` is one of `list`, `read`, `edit` or `add`. Return the list the screen should show: a plugin may reorder entries or leave some out, but it cannot add a field and it cannot change a field's `name` or `type`. The screen's permission check still runs first.

```php
use Tardis\Contracts\Plugins\Features\Filter\FilterMedia;
use Tardis\Contracts\Plugins\GenericPlugin;
use Illuminate\Support\Collection;

class ImageOnlyMedia implements GenericPlugin, FilterMedia
{
    public function name(): string { return 'Images only'; }
    public function description(): string { return 'Hides non-image files from the library.'; }

    public function filterMedia(Collection $items): Collection
    {
        return $items->filter(fn (array $item) => $item['type'] === 'directory'
            || str_starts_with($item['type'], 'image/'))->values();
    }
}
```

```php
use Tardis\Contracts\Plugins\Features\Filter\FilterLayouts;

class HideStatusFromThePostList implements GenericPlugin, FilterLayouts
{
    public function name(): string { return 'Hide status'; }
    public function description(): string { return 'Leaves the status column out of the post list.'; }

    public function filterLayout(array $fields, string $slug, string $screen): array
    {
        if ($slug !== 'posts' || $screen !== 'list') {
            return $fields;
        }

        return array_values(array_filter($fields, fn (array $field) => $field['name'] !== 'status'));
    }
}
```

A plugin may declare other plugin names in an optional `dependencies()` method. The Plugins screen shows each name with its status as text (enabled, disabled or missing); `PluginManager::getPluginInfo()` returns `dependencies` as a list of `['name' => string, 'status' => 'enabled'|'disabled'|'missing']`, computed by the plugin manager:

```php
public function dependencies(): array
{
    return ['seo'];                  // or ['seo' => '^1.0'] to document a constraint
}
```

## 5. Best practices

- keep plugin names stable and unique
- expose menu items through the `MenuItems` contract
- do not add one-off route conflicts into the core admin route file
- use the plugin system to keep feature registration modular
- prefer `section()` grouping so the sidebar stays readable
- gate plugin pages yourself: `tardis.admin` only proves the user is logged in; use `MenuItem::permission()` for visibility and `BreadAuthorization` / your own check for access

## 6. Plugin lifecycle

The plugin manager handles registration and activation state. Once enabled, a plugin can contribute:

- menu entries
- admin views
- settings providers
- dashboard widgets
- filtered menu, widget, media and BREAD layouts
- declared dependencies shown on the Plugins screen

This keeps the package extension-friendly and avoids a monolithic admin implementation.
