<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Tardis\Auth\Abilities;
use Tardis\Auth\BreadAuthorization;
use Tardis\Contracts\Plugins\Features\Provider\SettingsComponent;
use Tardis\Facades\Tardis;

new #[Title('tardis::plugins.plugin_manager')] #[Layout('tardis::layouts.admin')] class extends Component
{
    public array $plugins = [];

    public int $enabledCount = 0;

    public ?string $message = null;

    /** Slug of the plugin whose settings dialog is open. */
    public ?string $settingsFor = null;

    /**
     * Runs on every request, not only on mount: Livewire keeps component state
     * between updates, so a permission revoked after the page opened must
     * still stop the next action.
     */
    public function boot(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::PLUGINS);
    }

    public function mount(): void
    {
        $this->refreshPlugins();
    }

    public function refreshPlugins(): void
    {
        $this->plugins = Tardis::plugins()->all()->map(function ($plugin, $name) {
            $instance = $plugin['instance'];
            $info = Tardis::plugins()->getPluginInfo($name);

            return [
                'name' => method_exists($instance, 'label') ? $instance->label() : $instance->name(),
                'slug' => $name,
                'type' => $plugin['type'],
                'description' => method_exists($instance, 'description') ? $instance->description() : null,
                'enabled' => Tardis::plugins()->isEnabled($name),
                'locked' => Tardis::plugins()->isLocked($name),
                'version' => $info['version'] ?? null,
                'dependencies' => $info['dependencies'] ?? [],
                'settings' => $this->settingsComponentFor($name) !== null,
            ];
        })->toArray();

        $this->enabledCount = Tardis::plugins()->enabled()->count();
    }

    /**
     * The settings component of an enabled plugin, resolved from the plugin
     * itself: the name never comes from the request.
     */
    public function settingsComponentFor(string $slug): ?string
    {
        if (! Tardis::plugins()->isEnabled($slug)) {
            return null;
        }

        $instance = Tardis::plugins()->get($slug);

        return $instance instanceof SettingsComponent ? $instance->settingsComponent() : null;
    }

    public function openSettings(string $slug): void
    {
        $this->settingsFor = $this->settingsComponentFor($slug) !== null ? $slug : null;
    }

    public function closeSettings(): void
    {
        $this->settingsFor = null;
    }

    public function enable(string $name): void
    {
        Tardis::plugins()->enable($name);
        app(\Tardis\Bread\ActivityLogger::class)->audit('tardis.plugin', 'enabled', ['plugin' => $name]);
        $this->refreshPlugins();
    }

    public function disable(string $name): void
    {
        try {
            Tardis::plugins()->disable($name);
            app(\Tardis\Bread\ActivityLogger::class)->audit('tardis.plugin', 'disabled', ['plugin' => $name]);
            $this->message = null;
        } catch (\LogicException) {
            $this->message = __('tardis::plugins.cannot_disable');
        }

        $this->refreshPlugins();
    }
}; ?>

@php
$typeLabels = [
    'authentication' => ['label' => __('tardis::plugins.types.authentication'), 'class' => 'badge-primary'],
    'authorization' => ['label' => __('tardis::plugins.types.authorization'), 'class' => 'badge-secondary'],
    'formfield' => ['label' => __('tardis::plugins.types.formfield'), 'class' => 'badge-accent'],
    'theme' => ['label' => __('tardis::plugins.types.theme'), 'class' => 'badge-info'],
    'generic' => ['label' => __('tardis::plugins.types.generic'), 'class' => 'badge-ghost'],
    'unknown' => ['label' => __('tardis::plugins.types.unknown'), 'class' => 'badge-neutral'],
];
@endphp

<div>
    <x-tardis::page-header
        :title="__('tardis::plugins.plugin_manager')"
        :description="__('tardis::plugins.summary', ['registered' => count($plugins), 'enabled' => $enabledCount])"
    />

    @if ($message)
        <div class="alert alert-warning mb-4" role="alert">
            <span>{{ $message }}</span>
        </div>
    @endif

    @if (empty($plugins))
        <div class="card bg-base-100 border border-base-300">
            <div class="card-body text-center py-12">
                <x-tardis::icon name="puzzle-piece" class="w-16 h-16 mx-auto text-base-content/30" />
                <h3 class="text-lg font-semibold mt-4">{{ __('tardis::plugins.no_plugins_installed') }}</h3>
                <p class="text-base-content/60 mt-2">
                    {{ __('tardis::plugins.install_via') }} <code class="badge badge-ghost">composer require tardis/plugin-name</code>
                </p>
            </div>
        </div>
    @else
        <div class="card bg-base-100 border border-base-300">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('tardis::plugins.plugin') }}</th>
                            <th scope="col">{{ __('tardis::plugins.type') }}</th>
                            <th scope="col">{{ __('tardis::plugins.status') }}</th>
                            <th class="text-end" scope="col">{{ __('tardis::plugins.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($plugins as $plugin)
                            @php
                                $typeInfo = $typeLabels[$plugin['type']] ?? $typeLabels['unknown'];
                            @endphp
                            <tr class="{{ $plugin['enabled'] ? '' : 'opacity-50' }}">
                                <td>
                                    <div class="font-semibold">{{ $plugin['name'] }}</div>
                                    <div class="text-xs text-base-content/50">{{ $plugin['slug'] }}</div>
                                    @if ($plugin['version'])
                                        <div class="text-xs text-primary">v{{ $plugin['version'] }}</div>
                                    @endif
                                    @if (! empty($plugin['dependencies']))
                                        <div class="mt-1 flex flex-wrap items-center gap-1 text-xs" data-dependencies>
                                            <span class="text-base-content/50">{{ __('tardis::plugins.dependencies') }}:</span>
                                            @foreach ($plugin['dependencies'] as $dependency)
                                                @php
                                                    $dependencyState = $dependency['status'];
                                                    $dependencyClass = match ($dependencyState) {
                                                        'enabled' => 'badge-success',
                                                        'disabled' => 'badge-warning',
                                                        default => 'badge-error',
                                                    };
                                                    $dependencyLabel = match ($dependencyState) {
                                                        'enabled' => __('tardis::plugins.dependency_enabled'),
                                                        'disabled' => __('tardis::plugins.dependency_disabled'),
                                                        default => __('tardis::plugins.dependency_missing'),
                                                    };
                                                    $dependencyStateLabel = match ($dependencyState) {
                                                        'enabled' => __('tardis::plugins.dependency_status_enabled'),
                                                        'disabled' => __('tardis::plugins.dependency_status_disabled'),
                                                        default => __('tardis::plugins.dependency_status_missing'),
                                                    };
                                                @endphp
                                                <span
                                                    class="badge badge-sm {{ $dependencyClass }}"
                                                    title="{{ $dependencyLabel }}"
                                                >{{ $dependency['name'] }} ({{ $dependencyStateLabel }})</span>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if ($plugin['description'])
                                        <div class="text-sm text-base-content/70 mt-1">
                                            {{ $plugin['description'] }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $typeInfo['class'] }} badge-sm">
                                        {{ $typeInfo['label'] }}
                                    </span>
                                </td>
                                <td>
                                    @if ($plugin['enabled'])
                                        <span class="badge badge-success badge-sm gap-1">
                                            <x-tardis::icon name="check-circle" class="w-3 h-3" />
                                            {{ __('tardis::plugins.enabled') }}
                                        </span>
                                    @else
                                        <span class="badge badge-ghost badge-sm gap-1">
                                            <x-tardis::icon name="x-circle" class="w-3 h-3" />
                                            {{ __('tardis::plugins.disabled') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($plugin['settings'])
                                        <button type="button" wire:click="openSettings(@js($plugin['slug']))" class="btn btn-ghost btn-sm">
                                            <x-tardis::icon name="cog-6-tooth" class="w-4 h-4" />
                                            {{ __('tardis::plugins.settings') }}
                                        </button>
                                    @endif
                                    @if ($plugin['locked'])
                                        <span class="badge badge-ghost badge-sm gap-1">
                                            <x-tardis::icon name="lock-closed" class="w-3 h-3" />
                                            {{ __('tardis::plugins.required') }}
                                        </span>
                                    @elseif ($plugin['enabled'])
                                        <button
                                            wire:click="disable(@js($plugin['slug']))"
                                            class="btn btn-ghost btn-sm text-error"
                                        >
                                            <x-tardis::icon name="power" class="w-4 h-4" />
                                            {{ __('tardis::plugins.disable') }}
                                        </button>
                                    @else
                                        <button
                                            wire:click="enable(@js($plugin['slug']))"
                                            class="btn btn-ghost btn-sm text-success"
                                        >
                                            <x-tardis::icon name="power" class="w-4 h-4" />
                                            {{ __('tardis::plugins.enable') }}
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($settingsFor && ($settingsName = $this->settingsComponentFor($settingsFor)))
        <div class="modal modal-open" role="dialog" aria-modal="true" wire:keydown.escape.window="closeSettings">
            <div class="modal-box max-w-3xl">
                <livewire:dynamic-component :is="$settingsName" :key="'plugin-settings-'.$settingsFor" />

                <div class="modal-action">
                    <button type="button" wire:click="closeSettings" class="btn">{{ __('tardis::appearance.close') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
