<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Concerns\HasOptions;
use Tardis\Formfields\Formfield;

class RadioField extends Formfield
{
    use HasOptions;

    protected array $configurable = ['options'];

    public function type(): string
    {
        return 'radio';
    }

    public function render(): string
    {
        return 'tardis::formfields.radio';
    }

    protected function extraViewData(): array
    {
        return [
            'options' => $this->options,
        ];
    }
}
