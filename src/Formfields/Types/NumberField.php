<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Formfield;

class NumberField extends Formfield
{
    public function transform(mixed $value): mixed
    {
        if (blank($value)) {
            return null;
        }

        return (float) $value;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'number';
    }

    public function render(): string
    {
        return 'tardis::formfields.number';
    }
}
