<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Tardis\Contracts\Plugins\Features\Filter\FilterLayouts;
use Tardis\Plugins\PluginManager;

/**
 * Resolves the field entries a BREAD screen renders, after the enabled plugins
 * have had a chance to reorder or remove them.
 *
 * The definition stays the source of truth: a plugin decides which of its
 * fields appear and in what order, but it cannot add a column the definition
 * does not declare or one the screen is not allowed to show. The builder and
 * the management screens read the raw definition instead, so filtering a
 * layout never writes a plugin's view back into the JSON file.
 */
class BreadLayoutResolver
{
    public function __construct(protected PluginManager $plugins) {}

    /**
     * The field definitions for one screen, in the order it should render them.
     *
     * @param  array<string, mixed>  $bread  the definition as the page sees it
     * @return array<int, array<string, mixed>>
     */
    public function fields(array $bread, string $screen): array
    {
        $declared = [];

        foreach ((array) ($bread['fields'] ?? []) as $field) {
            if (is_array($field) && isset($field['name'])) {
                $declared[(string) $field['name']] = $field;
            }
        }

        $source = $this->sourceLayout($bread, $screen);
        $layout = $this->applyFilters($source, $screen);
        $resolved = [];

        foreach ($layout as $key => $entry) {
            foreach ($this->namedFields($key, $entry, $screen) as $name => $override) {
                $field = $declared[$name] ?? null;

                if ($field === null || ! $this->visibleOn($field, $screen)) {
                    continue;
                }

                $resolved[] = $override === null ? $field : array_merge($field, $override);
            }
        }

        // A definition with no layout for this screen keeps the old "show every
        // allowed field" behaviour. A layout that exists but leaves no field —
        // because a plugin removed them or every entry is unknown — stays empty
        // instead of quietly bringing back the columns that were filtered out.
        return $resolved !== [] || $source !== [] ? $resolved : $this->fallbackFields($bread, $screen);
    }

    /**
     * Apply every enabled FilterLayouts plugin to one screen's layout entries.
     * Keys are left untouched: a definition may name its columns (name =>
     * overrides) instead of listing names, and a plugin may preserve or replace
     * that shape as it sees fit.
     *
     * @param  array<string, mixed>  $bread
     * @return array<int|string, mixed>
     */
    public function layout(array $bread, string $screen): array
    {
        return $this->applyFilters($this->sourceLayout($bread, $screen), $screen);
    }

    /**
     * Run the layout through the enabled plugins in registration order. A
     * plugin that returns something other than an array (possible for a class
     * compiled against an older contract) leaves the previous result in place
     * instead of breaking the page.
     *
     * @param  array<int|string, mixed>  $layout
     * @return array<int|string, mixed>
     */
    protected function applyFilters(array $layout, string $screen): array
    {
        foreach ($this->plugins->enabledWith(FilterLayouts::class) as $plugin) {
            $filtered = $plugin->filterLayouts($layout, $screen);

            if (is_array($filtered)) {
                $layout = $filtered;
            }
        }

        return $layout;
    }

    /**
     * The layout key backing a screen. Edit and add share the edit grouping;
     * the screen name still reaches the plugin so it can tell them apart.
     *
     * @param  array<string, mixed>  $bread
     * @return array<int|string, mixed>
     */
    protected function sourceLayout(array $bread, string $screen): array
    {
        $layout = (array) ($bread['layout'] ?? []);

        $entries = match ($screen) {
            'list' => $layout['list'] ?? $layout['browse'] ?? [],
            'read' => $layout['view'] ?? $layout['read'] ?? [],
            'edit', 'add' => $layout['edit'] ?? [],
            default => [],
        };

        return is_array($entries) ? $entries : [];
    }

    /**
     * Name => override for every field an entry mentions. On the form screens
     * a top-level entry is an edit tab, so its `fields` are the actual fields;
     * the other screens name fields directly.
     *
     * @return array<string, array<string, mixed>|null>
     */
    protected function namedFields(int|string $key, mixed $entry, string $screen): array
    {
        if (($screen === 'edit' || $screen === 'add')
            && is_array($entry)
            && ! isset($entry['type'])
            && isset($entry['fields'])
            && is_array($entry['fields'])) {
            $fields = [];

            foreach ($entry['fields'] as $fieldKey => $field) {
                foreach ($this->namedField($fieldKey, $field) as $name => $override) {
                    $fields[$name] = $override;
                }
            }

            return $fields;
        }

        return $this->namedField($key, $entry);
    }

    /**
     * Name => override for one field entry. A layout may list bare names, name
     * a field with an array (`name => overrides`), or carry a `name` key; all
     * three reach the same field, and an empty override array means "defaults".
     *
     * @return array<string, array<string, mixed>|null>
     */
    protected function namedField(int|string $key, mixed $entry): array
    {
        if (is_string($key) && $key !== '') {
            return [$key => is_array($entry) && $entry !== [] ? $entry : null];
        }

        if (is_string($entry) && $entry !== '') {
            return [$entry => null];
        }

        if (is_array($entry) && isset($entry['name']) && is_string($entry['name']) && $entry['name'] !== '') {
            return [$entry['name'] => $entry];
        }

        return [];
    }

    /**
     * Whether the definition lets this screen show the field at all.
     *
     * @param  array<string, mixed>  $field
     */
    protected function visibleOn(array $field, string $screen): bool
    {
        $flag = match ($screen) {
            'read' => 'read',
            'edit' => 'edit',
            'add' => 'add',
            default => 'browse',
        };

        return (bool) ($field[$flag] ?? true);
    }

    /**
     * With no usable layout entries, a screen falls back to every field it may
     * show, exactly as BREAD pages have always done.
     *
     * @param  array<string, mixed>  $bread
     * @return array<int, array<string, mixed>>
     */
    protected function fallbackFields(array $bread, string $screen): array
    {
        return array_values(array_filter(
            (array) ($bread['fields'] ?? []),
            fn ($field) => is_array($field) && $this->visibleOn($field, $screen),
        ));
    }
}
