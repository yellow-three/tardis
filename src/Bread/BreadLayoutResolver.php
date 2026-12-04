<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Tardis\Contracts\Plugins\Features\Filter\FilterLayouts;
use Tardis\Plugins\PluginManager;

/**
 * Passes the field list a BREAD screen is about to show through the enabled
 * FilterLayouts plugins.
 *
 * The screen builds its own list exactly as it always did; this class only
 * lets a plugin reorder or remove entries. A plugin cannot add a field, and it
 * cannot change a field's name or type: the result is matched back to the
 * screen's input. The definition stays the source of truth, so filtering a
 * screen never writes a plugin's view back into the JSON file.
 */
class BreadLayoutResolver
{
    public function __construct(protected PluginManager $plugins) {}

    /**
     * Run the screen's field list through every enabled plugin, in the order
     * the plugins were registered.
     *
     * @param  array<int, array<string, mixed>>  $fields  exactly what the screen built
     * @return array<int, array<string, mixed>>
     */
    public function filter(array $fields, string $slug, string $screen): array
    {
        $plugins = $this->plugins->enabledWith(FilterLayouts::class);

        // With no plugin the screen keeps exactly the list it built, including
        // a layout entry that no field in the definition backs.
        if ($plugins->isEmpty()) {
            return $fields;
        }

        $original = [];
        $nameless = [];

        foreach ($fields as $field) {
            $name = $field['name'] ?? null;

            if (is_string($name) && $name !== '') {
                $original[$name] = $field;
            } else {
                $key = $this->identity($field);
                $nameless[$key] = ($nameless[$key] ?? 0) + 1;
            }
        }

        $filtered = $fields;

        foreach ($plugins as $plugin) {
            $result = $plugin->filterLayout($filtered, $slug, $screen);

            // A class compiled against an older contract may return something
            // else; keep the previous list instead of breaking the page.
            if (is_array($result)) {
                $filtered = $result;
            }
        }

        $resolved = [];
        $seen = [];

        foreach ($filtered as $entry) {
            $name = null;
            $override = null;

            if (is_string($entry) && $entry !== '') {
                $name = $entry;
            } elseif (is_array($entry)) {
                $candidate = $entry['name'] ?? null;

                if (! is_string($candidate) || $candidate === '') {
                    // An entry with no name can only survive unchanged from the
                    // screen's own list; a plugin cannot invent one.
                    if ($this->takeNameless($entry, $nameless)) {
                        $resolved[] = $entry;
                    }

                    continue;
                }

                $name = $candidate;
                $override = $entry;
            } else {
                continue;
            }

            if (! isset($original[$name]) || isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            $resolved[] = $this->merge($original[$name], $override);
        }

        return $resolved;
    }

    /**
     * Merge a plugin's entry over the screen's original one, but keep the
     * original name and type so a field cannot be replaced with another column
     * or rendered by a type the definition does not declare.
     *
     * @param  array<string, mixed>  $original
     * @param  array<string, mixed>|null  $override
     * @return array<string, mixed>
     */
    protected function merge(array $original, ?array $override): array
    {
        if ($override === null) {
            return $original;
        }

        $field = array_merge($original, $override);
        $field['name'] = $original['name'];

        if (array_key_exists('type', $original)) {
            $field['type'] = $original['type'];
        } else {
            unset($field['type']);
        }

        return $field;
    }

    /**
     * Consume one of the screen's own nameless entries. A plugin may move it,
     * but it cannot invent one or change its shape.
     *
     * @param  array<string, mixed>  $entry
     * @param  array<string, int>  $nameless
     */
    protected function takeNameless(array $entry, array &$nameless): bool
    {
        $key = $this->identity($entry);

        if (($nameless[$key] ?? 0) < 1) {
            return false;
        }

        $nameless[$key]--;

        return true;
    }

    /** A stable key for an entry that has no name to match on. */
    protected function identity(array $entry): string
    {
        return hash('xxh128', serialize($entry));
    }
}
