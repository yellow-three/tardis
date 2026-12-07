# Customizing Tardis

Most changes need no fork: register something in a service provider of your application, or add a key to a BREAD definition. Every example below is exercised by `tests/Feature/CustomizationGuideTest.php`, so the code here is code that runs.

- [Actions on records](#actions-on-records)
- [A field type of your own](#a-field-type-of-your-own)
- [Computed and related values in listings](#computed-and-related-values-in-listings)
- [Replacing a BREAD screen](#replacing-a-bread-screen)
- [Overriding views](#overriding-views)
- [Styling the panel with your own Tailwind build](#styling-the-panel-with-your-own-tailwind-build)
- [Panel routes of your own](#panel-routes-of-your-own)
- [Signing in with another guard](#signing-in-with-another-guard)
- [Soft deletes](#soft-deletes)
- [Export, import and bulk actions on every match](#export-import-and-bulk-actions-on-every-match)
- [Who sees what](#who-sees-what)
- [Panel settings](#panel-settings)

## Actions on records

An action is a button on each row of a BREAD list (and, when `$bulk` is true, on the selection too). Extend `Tardis\Bread\Action` and implement `handle()`:

```php
namespace App\Tardis;

use Illuminate\Database\Eloquent\Model;
use Tardis\Bread\Action;

class PublishAction extends Action
{
    public string $icon = 'check-circle';

    public ?string $permission = 'edit'; // checked as "edit {slug}"

    public bool $bulk = true;

    public function getTitle(): string
    {
        return __('Publish');
    }

    public function appliesTo(Model $record): bool
    {
        return $record->status !== 'published';
    }

    public function handle(Model $record, string $slug): mixed
    {
        return $record->update(['status' => 'published']);
    }
}
```

Register it for one BREAD, or for all of them with `'*'`:

```php
use Tardis\Facades\Tardis;

public function boot(): void
{
    Tardis::addAction('posts', \App\Tardis\PublishAction::class);
}
```

`Tardis::replaceAction('posts', 'delete', MyDelete::class)` swaps a built-in action (`delete`, `restore`, `force-delete`); `Tardis::manipulateActions('posts', fn ($actions) => $actions->reject(fn ($action) => $action->name() === 'force-delete'))` edits the list freely (it receives a collection of action objects). An action's name is its class name in kebab case without `Action` (`PublishAction` → `publish`).

## A field type of your own

A field type is a `Tardis\Formfields\Formfield` subclass: a `type()` name, a Blade view from `render()`, and hooks for each screen.

```php
namespace App\Tardis;

use Tardis\Formfields\Formfield;

class RatingField extends Formfield
{
    protected array $configurable = ['max'];

    public int $max = 5;

    public function type(): string
    {
        return 'rating';
    }

    public function render(): string
    {
        return 'tardis-fields.rating'; // resources/views/tardis-fields/rating.blade.php
    }

    public function browse(mixed $value): mixed
    {
        return str_repeat('★', (int) $value);
    }

    public function store(mixed $value): mixed
    {
        return max(0, min($this->max, (int) $value));
    }

    protected function extraViewData(): array
    {
        return ['max' => $this->max];
    }
}
```

The view receives `$model` (the `wire:model` path), `$id`, `$label`, `$disabled` and whatever `extraViewData()` returns:

```blade
<input type="range" min="0" max="{{ $max }}" id="{{ $id }}" wire:model="{{ $model }}" class="range" />
```

Register the type, then use it in any definition (`"type": "rating", "max": 10`); the builder lists it too:

```php
Tardis::formfields()->registerType('rating', \App\Tardis\RatingField::class);
```

Hooks: `browse()` / `read()` shape the value a list or detail page shows (return text, it is escaped), `edit()` / `add()` the value a form opens with, `store()` / `update()` what is written, and `stored()` / `updated()` run after the record is saved, for relations. Return `true` from `isRelation()` for a field that has no column of its own. A plugin can ship field types as a `FormfieldPlugin` (see [PLUGIN_GUIDE.md](PLUGIN_GUIDE.md)).

## Computed and related values in listings

A listing column reads `accessor` when the field has one, so a related or computed value needs no custom code:

```json
{"name": "author", "type": "text", "accessor": "author.name", "add": false, "edit": false}
```

For a model accessor (`getExcerptAttribute()`, or an `Attribute` cast), add a field named after the attribute with `add` and `edit` set to `false`: the list and the detail page read it like a column, and the forms leave it alone. For a related record that should be picked on the form, use a relation field instead (`belongs_to`, `has_one`, `belongs_to_many`, `has_many`; see [EXAMPLE_BREAD.md](EXAMPLE_BREAD.md)).

## Replacing a BREAD screen

A definition's `components` replaces the Livewire component behind any of `browse`, `add`, `edit`, `read` and `order` for that BREAD only. The URL stays the same; the override is registered under the stock route's name plus the slug (`tardis.bread.index.posts`, `tardis.bread.edit.posts`, …), ahead of the stock route.

```json
{"slug": "posts", "components": {"browse": "post-board"}}
```

Your component receives the same `slug` (and `id`) parameters as the stock one. It is a page like any other admin page, so it should declare `#[Layout('tardis::layouts.admin')]` and check `app(\Tardis\Auth\BreadAuthorization::class)->authorize('browse', $this->slug)` in `boot()`.

## Overriding views

`php artisan vendor:publish --tag=tardis-views` copies the layouts, Blade components, form field views, widgets and partials to `resources/views/vendor/tardis`; a file there wins over the package's. A published layout keeps `<x-tardis::head />` and `<x-tardis::scripts />`: they hold the order the assets must load in. Livewire pages are not published (Livewire reads them from the package only); replace a BREAD screen through `components`, and add your own pages as routes.

## Styling the panel with your own Tailwind build

The panel ships a precompiled stylesheet (Tailwind 4 + daisyUI 5) built only from the package's own templates, so your application needs no Node build to use it. Most changes need no build either: pick a theme on Settings or edit one on the Themes screen, add one-off rules to `appearance.custom_css` (Settings → appearance), or list stylesheet URLs under `tardis.assets.css` — they are loaded after the core stylesheet on every admin page.

When you [publish and override Tardis' views](#overriding-views) and use Tailwind classes the package's stylesheet does not contain, build a small extra stylesheet in your own Vite setup. Keep it a separate entry and scan only what you added:

```css
/* resources/css/tardis-extra.css */
@import "tailwindcss" source(none);

@source "../views/vendor/tardis";
/* Only if your overrides reuse or compose the package's markup: */
@source "../../vendor/yellow-three/tardis/resources/views";
```

Both `@source` paths are relative to this CSS file: `../views/vendor/tardis` is where the published views live, and `../../vendor/yellow-three/tardis/resources/views` is the package. Do not add `@plugin "daisyui"`: daisyUI's component classes already come from the core stylesheet, and a second daisyUI build would fight the runtime `[data-theme]` rules. Use the theme's CSS variables (`var(--color-primary)`, `var(--color-base-100)`) instead of re-declaring a theme.

Load the built file through `tardis.assets.css`, or register it with `Tardis::addCss()` (also `app(\Tardis\Assets\AssetManager::class)->addCss()`). A config file is read before the application boots, so it cannot call `Vite::asset()`: either give the entry a stable public path (`'css' => ['/build/tardis-extra.css']` in `config/tardis.php`) or use a service provider for the hashed URL:

```php
use Illuminate\Support\Facades\Vite;
use Tardis\Facades\Tardis;

public function boot(): void
{
    Tardis::addCss(Vite::asset('resources/css/tardis-extra.css'));
}
```

HMR covers only this extra stylesheet, and only while your own `npm run dev` is running; the core panel stylesheet is precompiled and never enters your dev server.

Don't:
- add `@plugin "daisyui"` to the extra stylesheet or load a second daisyUI build on a panel page;
- re-declare a theme or write `[data-theme]` rules — change the theme's variables, or use `var(--color-*)` for a one-off rule;
- scan your whole application (or drop `source(none)`), which would put a second copy of Tailwind's preflight and utilities on panel pages;
- expect the core stylesheet to pick up classes from your views — it only scans the package;
- call `Vite::asset()` when no build exists yet, since the missing manifest throws; use the fixed path in that environment.

## Panel routes of your own

Pages of your own that belong inside the panel open their group through `Tardis\Http\PanelRoutes`, which applies the admin prefix, the `tardis.` name prefix and the panel middleware:

```php
use Illuminate\Support\Facades\Route;
use Tardis\Http\PanelRoutes;

PanelRoutes::panel(function () {
    Route::livewire('/reports', 'reports')->name('reports'); // /admin/reports, tardis.reports
});
```

Add a sidebar entry with `Tardis::menu()->addItems((new \Tardis\Menu\MenuItem('Reports', 'heroicon-o-chart-bar'))->route('tardis.reports'))`. A plugin adds routes through the `Provider\Routes` contract instead.

## Signing in with another guard

The built-in `SessionAuthenticationPlugin` uses the default guard. To sign in to the panel with another one, extend it and register it under its own key; the authentication plugin registered last is the one used:

```php
namespace App\Tardis;

use Tardis\Auth\SessionAuthenticationPlugin;

class StaffAuthentication extends SessionAuthenticationPlugin
{
    public function guard(): string
    {
        return 'staff';
    }

    public function name(): string
    {
        return 'staff-authentication';
    }
}
```

```php
$plugins = app(\Tardis\Plugins\PluginManager::class);
$plugins->register('staff-authentication', \App\Tardis\StaffAuthentication::class);
$plugins->enableByDefault('staff-authentication');
```

The users screen and the profile page work on `auth.providers.users.model`; point that, or `tardis.users.columns`, at the staff model's table if it differs.

## Soft deletes

When the model uses `SoftDeletes` and the definition has `"soft_delete": true` (the builder's *Enable soft delete* switch), the list gets a *trashed* filter (without / with / only) and the *restore* and *force delete* actions appear on trashed rows. Deleting stays a soft delete. Without the switch, trashed records stay hidden as Eloquent hides them.

## Export, import and bulk actions on every match

*Export CSV* on a BREAD list writes the columns the list shows, for the records the current search, filters and sort select. Password fields and the model's `$hidden` attributes are left out; set `tardis.bread.export` to `false` to remove the button. Ticking the header checkbox selects the page; *Select all N matching records* then makes a bulk action (`$bulk = true`) run on every match, each record authorised on its own, up to `tardis.bread.bulk_limit`.

*Import CSV* reads a file whose header names the columns by field name or label (an exported file works). A row with the key of an existing record updates it, others are added; every row is validated with the field rules first, and one invalid row means nothing is written. File, image, media, password, rich text and translatable fields and to-many relations are not imported. `tardis.bread.import`, `import_limit` and `import_max_kb` control it.

## Auth settings

The `auth.*` panel settings control sign-in and passwords:

| Key | What it does |
| --- | --- |
| `auth.redirect-after-login` | Where to go after a successful sign-in. Only a same-site relative path is accepted (starts with a single `/`, no `//`, no backslash, no scheme, no control characters or whitespace); anything else falls back to the dashboard. |
| `auth.redirect-after-logout` | Where to go after signing out. Same path rule; anything else falls back to the login page. |
| `auth.password-min-length` | Minimum password length for new passwords (users, profile, reset). It is clamped to 8–128, so it can never go below the default floor of 8. |
| `auth.two-factor` | When on, every panel user must set up two-factor authentication before using the panel. It never turns two-factor authentication off, and it does nothing when two-factor authentication is disabled in configuration (`tardis.two_factor.enabled`). |

## Who sees what

- `scope`: a model scope applied to the list, search, relation pickers and every record lookup, so a record outside it cannot be opened by URL either (`"scope": "published"`).
- `owner_column`: the column holding a record's owner (`"owner_column": "user_id"`). Users without `manage {policy}` see, open and change only their own records; new records belong to their creator.
- A field's `ability` (`"ability": "see salaries"`): the field is hidden from lists, record pages, forms, export, import and history for users without it.
- `policy`: the word abilities are built from, when several BREADs should share permissions (`"policy": "content"` → `browse content`, `edit content`).
- A Laravel policy for the model keeps working: `Tardis\Policies\BasePolicy` answers through the same abilities the pages check.

## Panel settings

The panel reads these keys from the Settings screen. The `admin.*` (except `ui-components`) and `media.*` keys only take effect once an admin changes them from the shipped preset value (`SettingsManager::customized()`): the preset is served while nothing is saved and saving the screen copies it, so a preset, missing or blank value keeps the behaviour the panel had before the setting existed (translated names, the 1.25rem icons, `config/tardis.php` for media).

| Key | Changes | Limits / notes |
| --- | --- | --- |
| `admin.title` | The panel name: the `<title>` suffix on admin and sign-in pages, the default header title, and the sign-in heading. | Blank falls back to the built-in translation (`tardis::shell.brand.name` / `tardis::shell.brand.admin`). |
| `admin.sidebar-title` | The first line of the sidebar brand. | Blank falls back to `tardis::shell.brand.name`. |
| `admin.sidebar-description` | The second line of the sidebar brand. | Blank falls back to `tardis::shell.brand.panel`. |
| `admin.icon-size` | Size of the sidebar menu icons (Tailwind spacing step). | 4 = 1rem … 8 = 2rem, clamped to 4–8. The preset 5 is the built-in 1.25rem. |
| `admin.ui-components` | Shows or hides the UI components reference page in the menu. | `hide` hides it; any other value shows it. |
| `admin.dark-mode` | Legacy fallback for the default colour mode. | Used only when `appearance.mode` is missing: `true` → `dark`, `false` → `light`. |
| `admin.theme` | Legacy fallback for the default dark theme. | Used only when `appearance.theme_dark` is missing, and only when it names a valid theme for the dark slot; otherwise ignored. |
| `appearance.mode` | Default colour mode (`light`, `dark`, `system`). | A user's own preference wins over this. |
| `appearance.theme_light` | Default theme used in light mode. | Must be a valid light theme; a user's own preference wins. |
| `appearance.theme_dark` | Default theme used in dark mode. | Must be a valid dark theme; a user's own preference wins. |
| `appearance.custom_css` | Extra CSS injected into the panel. | Stored and rendered as configured. |
| `media.allowed-extensions` | File extensions the media library accepts. | Can only narrow `tardis.media.allowed_mimes` from config (case-insensitive, dots ignored). An empty result or missing value falls back to config. |
| `media.max-file-size` | Maximum upload size in megabytes. | Can only lower `tardis.media.max_file_size` (KB) from config; `0` or missing falls back to config. |
| `media.disk` | Filesystem disk used for the media library. | Honoured only when the disk is defined in `config('filesystems.disks')`; otherwise config (`tardis.media.disk`). |
| `media.path` | Base folder for the media library on the disk. | `/` or empty falls back to config (`tardis.media.path`). Values containing `..`, backslashes, or absolute paths are ignored (config is used). |

The `auth.*` keys are described under [Auth settings](#auth-settings); like the admin and media keys they only take effect once changed from the shipped preset.
