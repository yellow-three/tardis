<?php

declare(strict_types=1);

namespace Tardis\Auth;

use Tardis\Auth\TwoFactor\TwoFactorAuthentication;
use Tardis\Settings\SettingsManager;

/**
 * The "auth" settings, read with safe defaults so a missing or invalid value
 * keeps today's behaviour.
 */
final class AuthSettings
{
    public function __construct(
        private readonly SettingsManager $settings,
        private readonly TwoFactorAuthentication $twoFactor,
    ) {}

    public function redirectAfterLogin(): string
    {
        return $this->resolvePath($this->value('auth.redirect-after-login')) ?? route('tardis.dashboard');
    }

    public function redirectAfterLogout(): string
    {
        return $this->resolvePath($this->value('auth.redirect-after-logout')) ?? route('tardis.login');
    }

    public function passwordMinLength(): int
    {
        $value = $this->value('auth.password-min-length');

        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1)) {
            return max(8, min(128, (int) $value));
        }

        return 8;
    }

    /**
     * Whether every panel user must confirm two-factor authentication before
     * using the panel. Never turns the feature off: it only applies when
     * two-factor is available at all.
     */
    public function twoFactorRequired(): bool
    {
        return $this->twoFactor->available() && $this->value('auth.two-factor') === true;
    }

    /**
     * A same-site relative path, or null when the value is missing or unsafe.
     * Accepts only a single leading "/", no "//", no backslash, no scheme and
     * no control characters or whitespace.
     */
    public function resolvePath(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || preg_match('/\A\/(?!\/)[^\\\\[:cntrl:][:space:]]*\z/', $value) !== 1) {
            return null;
        }

        if (str_contains($value, '://')) {
            return null;
        }

        return url($value);
    }

    /**
     * Only a value an admin changed from the shipped preset counts: the
     * preset's "/admin/..." paths would break a panel under another prefix.
     */
    private function value(string $key): mixed
    {
        return $this->settings->customized($key);
    }
}
