<?php

declare(strict_types=1);

namespace Tardis\Contracts\Plugins\Features\Filter;

use Illuminate\Support\Collection;

interface FilterMedia
{
    /**
     * Change the files a media listing shows.
     *
     * Each item is an array with type, name, path, relative_path, size, url and
     * last_modified. The filter decides what the browser and every media picker
     * display; it is not access control, so it cannot grant access to a path or
     * bypass an upload or delete rule.
     *
     * @param  Collection<int|string, mixed>  $items
     * @return Collection<int|string, mixed>
     */
    public function filterMedia(Collection $items): Collection;
}
