<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Illuminate\Support\Facades\Hash;
use Tardis\Formfields\Formfield;

class PasswordField extends Formfield
{
    public function transform(mixed $value): mixed
    {
        if (blank($value)) {
            return null;
        }

        return Hash::make($value);
    }

    public function skipWhenBlank(): bool
    {
        return true;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'password';
    }

    public function render(): string
    {
        return 'tardis::formfields.password';
    }
}
