<!DOCTYPE html>
@php($tardisTheme = app(\Tardis\Theme\ThemePreference::class)->resolve(auth()->id()))
@php($adminTitleSetting = filled($t = app(\Tardis\Settings\SettingsManager::class)->get('admin.title')) ? $t : null)
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \Tardis\Support\Locales::direction() }}" data-theme="{{ $tardisTheme['mode'] === 'light' ? $tardisTheme['light'] : $tardisTheme['dark'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ isset($title) ? __($title) : __('tardis::auth.login') }} - {{ $adminTitleSetting ?? __('tardis::shell.brand.name') }}</title>

    <x-tardis::head scope="auth" :theme="$tardisTheme" />
</head>
<body class="min-h-screen bg-base-200 flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 bg-primary rounded-2xl mb-4">
                <span class="text-primary-content text-2xl font-bold">T</span>
            </div>
            <h1 class="text-2xl font-bold">{{ $adminTitleSetting ?? __('tardis::shell.brand.admin') }}</h1>
        </div>

        <div class="card bg-base-100 shadow-xl">
            <div class="card-body">
                {{ $slot }}
            </div>
        </div>

        <p class="text-center text-sm text-base-content/50 mt-6">
            {{ __('tardis::misc.powered_by_tardis_framework') }}
        </p>

        @php($authLocales = \Tardis\Support\Locales::available())
        @if (count($authLocales) > 1)
            <form method="POST" action="{{ route('tardis.preferences.locale') }}" class="mt-3 flex justify-center">
                @csrf
                <label class="sr-only" for="tardis-auth-locale">{{ __('tardis::shell.language') }}</label>
                <select id="tardis-auth-locale" name="locale" class="select select-ghost select-sm w-auto" onchange="this.form.submit()">
                    @foreach ($authLocales as $authLocale)
                        <option value="{{ $authLocale }}" @selected(app()->getLocale() === $authLocale)>{{ \Tardis\Support\Locales::name($authLocale) }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-ghost btn-sm" type="submit">{{ __('tardis::misc.ok') }}</button></noscript>
            </form>
        @endif
    </div>

    <x-tardis::scripts scope="auth" />
</body>
</html>
