<?php

declare(strict_types=1);

namespace Tardis\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Tardis\Auth\Abilities;
use Tardis\Auth\AuthSettings;
use Tardis\Auth\BreadAuthorization;
use Tardis\Auth\Impersonation;
use Tardis\Auth\TwoFactor\TwoFactorAuthentication;
use Tardis\Plugins\PluginManager;

class AdminMiddleware
{
    public function __construct(
        protected PluginManager $pluginManager,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $auth = $this->pluginManager->authenticationPlugin();

        // Being logged in is not enough: the panel is for administrators, so once
        // the request is authenticated it must also hold the access ability.
        $authorized = function (Request $request) use ($next): mixed {
            // Signed in as someone who may not open the panel: rather than a
            // dead end on a 403 (the way back is a banner on panel pages),
            // the impersonation ends and the administrator is told why.
            $impersonation = app(Impersonation::class);

            if ($impersonation->active() && ! app(BreadAuthorization::class)->allowsAbility(Abilities::ACCESS)) {
                $impersonation->leave();

                // The key, not the text: this request still runs in the other
                // user's language; the users page translates it in the admin's.
                return redirect()->route('tardis.users.index')->with('error', 'tardis::users.impersonate_no_access');
            }

            app(BreadAuthorization::class)->authorizeAbility(Abilities::ACCESS);

            if (! $impersonation->active()) {
                $required = $this->twoFactorRequirementRedirect($request);

                if ($required !== null) {
                    return $required;
                }
            }

            // Announce the page so plugins can hook the request lifecycle.
            Event::dispatch('tardis.page', [$request]);

            return $next($request);
        };

        if ($auth) {
            return $auth->handleRequest($request, $authorized);
        }

        // Fallback: direct auth check if no AuthenticationPlugin registered
        if (! auth()->check()) {
            return redirect()->guest(route('tardis.login'));
        }

        return $authorized($request);
    }

    private function twoFactorRequirementRedirect(Request $request): ?RedirectResponse
    {
        $settings = app(AuthSettings::class);

        if (! $settings->twoFactorRequired()) {
            return null;
        }

        $user = $this->pluginManager->authenticationPlugin()?->user() ?? auth()->user();

        if (! $user instanceof Model) {
            return null;
        }

        if (app(TwoFactorAuthentication::class)->enabledFor($user)) {
            return null;
        }

        if ($this->isAllowedWhileTwoFactorRequired($request)) {
            return null;
        }

        return redirect()->route('tardis.profile')
            ->with('warning', __('tardis::profile.two_factor_required'));
    }

    private function isAllowedWhileTwoFactorRequired(Request $request): bool
    {
        $route = $request->route();
        $name = $route?->getName();

        if ($name === 'tardis.profile') {
            return true;
        }

        if ($name !== null && str_ends_with($name, 'livewire.update') && $request->isMethod('POST')) {
            return $this->isProfileLivewireUpdate($request);
        }

        return false;
    }

    private function isProfileLivewireUpdate(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            $snapshot = is_array($component) ? ($component['snapshot'] ?? null) : null;
            $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : $snapshot;

            if (! is_array($snapshot)) {
                return false;
            }

            $name = data_get($snapshot, 'memo.name') ?? data_get($snapshot, 'name');

            if ($name !== 'tardis::pages.profile') {
                return false;
            }
        }

        return true;
    }
}
