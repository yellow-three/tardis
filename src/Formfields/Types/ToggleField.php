<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Formfield;

class ToggleField extends Formfield
{
    public function transform(mixed $value): mixed
    {
        return (bool) $value;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'toggle';
    }

    public function render(): string
    {
        return 'tardis::formfields.toggle';
    }
}
