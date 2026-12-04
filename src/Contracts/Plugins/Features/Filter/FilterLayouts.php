<?php

declare(strict_types=1);

namespace Tardis\Contracts\Plugins\Features\Filter;

interface FilterLayouts
{
    /**
     * Change the field entries one BREAD screen renders.
     *
     * $screen is one of "list", "read", "edit" or "add"; $layout holds that
     * screen's entries from layout (field names, field overrides, or edit
     * tabs). Entries naming a field the definition does not have, or a field
     * the screen does not show, are ignored: a filter may reorder or remove
     * what the definition allows, never reveal a hidden column.
     *
     * @param  array<int, mixed>  $layout
     * @return array<int, mixed>
     */
    public function filterLayouts(array $layout, string $screen): array;
}
