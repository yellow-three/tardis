<?php

declare(strict_types=1);

namespace Tardis\Contracts\Plugins\Features\Filter;

interface FilterLayouts
{
    /**
     * Change the fields one BREAD screen is about to show.
     *
     * $fields is the ordered list of field arrays the screen built, exactly as
     * it is about to render them. $slug is the BREAD slug and $screen is one of
     * "list", "read", "edit" or "add". Return the list the screen should show.
     *
     * A plugin may reorder entries or remove them, but it may never add a field
     * and it may never change a field's name or type: the resolver keeps only
     * the entries the screen passed in and merges any overrides over the
     * original entry. The screen's permission check still runs first, so a
     * filter is not a way to reveal a hidden column.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    public function filterLayout(array $fields, string $slug, string $screen): array;
}
