<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Formfield;

class TimeField extends Formfield
{
    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'time';
    }

    public function render(): string
    {
        return 'tardis::formfields.time';
    }
}
