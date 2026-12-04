<?php

declare(strict_types=1);

use Livewire\Livewire;
use Tardis\Contracts\Plugins\Features\Provider\Widgets;
use Tardis\Contracts\Plugins\GenericPlugin;
use Tardis\Dashboard\DashboardLayout;
use Tardis\Dashboard\Widget;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Models\Role;
use Tardis\Plugins\PluginManager;

beforeEach(function () {
    $this->artisan('migrate');
    (new PermissionSeeder)->run();

    $this->role = Role::create(['name' => 'Editor', 'slug' => 'editor']);
});

test('opening the edit modal shows built-in widget titles under their permission slugs', function () {
    $component = Livewire::test('tardis::pages.roles')->call('editRole', $this->role->id);

    $html = $component->html();

    expect($html)->toContain('data-permission-widgets="view activity"');

    preg_match('/data-permission-widgets="view activity"[^>]*>(.*?)<\/div>/s', $html, $activityWidgets);
    $activityBlock = $activityWidgets[1] ?? '';

    expect($activityBlock)->toContain(__('tardis::dashboard.recent_activity'));
    expect($activityBlock)->toContain(__('tardis::dashboard.activity_chart'));

    preg_match('/data-permission-widgets="manage users"[^>]*>(.*?)<\/div>/s', $html, $userWidgets);
    $usersBlock = $userWidgets[1] ?? '';

    expect($usersBlock)->toContain(__('tardis::dashboard.users'));
});

test('a widget hidden by the dashboard layout is still listed', function () {
    app(DashboardLayout::class)->change('recent-activity', ['hidden' => true]);

    $component = Livewire::test('tardis::pages.roles')->call('editRole', $this->role->id);

    preg_match('/data-permission-widgets="view activity"[^>]*>(.*?)<\/div>/s', $component->html(), $activityWidgets);

    expect($activityWidgets[1] ?? '')->toContain(__('tardis::dashboard.recent_activity'));
});

test('a widget with unknown permission is listed under unknown section and widget with no permission listed as visible to everyone', function () {
    $plugins = app(PluginManager::class);
    $plugins->register('widgets-unknown-test', WidgetsUnknownTestPlugin::class);
    $plugins->enable('widgets-unknown-test');

    $html = Livewire::test('tardis::pages.roles')
        ->call('editRole', $this->role->id)
        ->html();

    expect($html)->toContain('data-unknown-widget-permissions');
    expect($html)->toContain('Ghost Widget');
    expect($html)->toContain('unknown.thing.slug');

    preg_match('/data-everyone-widgets[^>]*>(.*?)<\/p>/s', $html, $everyoneWidgets);

    expect($everyoneWidgets[1] ?? '')->toContain('Public Widget');
});

test('a permission with no widgets does not render a widget line', function () {
    $component = Livewire::test('tardis::pages.roles')->call('editRole', $this->role->id);

    $component->assertDontSee('data-permission-widgets="manage roles"', false);
});

class WidgetsUnknownTestPlugin implements GenericPlugin, Widgets
{
    public function name(): string
    {
        return 'wut';
    }

    public function description(): string
    {
        return 'wut';
    }

    public function provideWidgets(): array
    {
        return [
            (new Widget('tardis::widgets.users', 'Ghost Widget'))->key('ghost-widget')->permission('unknown.thing.slug'),
            (new Widget('tardis::widgets.users', 'Public Widget'))->key('public-widget'),
        ];
    }
}
