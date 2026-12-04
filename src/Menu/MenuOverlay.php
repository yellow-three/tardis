<?php

declare(strict_types=1);

namespace Tardis\Menu;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Tardis\State\UsesStateStore;
use Tardis\Support\LegacyNames;
use Tardis\Support\SafeUrl;

/**
 * What an administrator changed about the sidebar, kept in
 * storage/tardis/menus.json on top of the items code defines: hide, rename,
 * re-section, re-order, place one item under another, and add links of their
 * own. Code-defined items are
 * never edited; deleting the file restores the original menu.
 *
 * File shape:
 *   { "items":  { "<item id>": { "hidden": true, "title": "…", "order": 5, "section": "…", "parent": "<item id>" } },
 *     "custom": [ { "id": "custom-ab12", "title": "…", "url": "…", "icon": "…", "section": "…",
 *                   "order": 90, "permission": null, "new_tab": false } ] }
 *
 * An item "title" may also be a locale map ({"en": "…", "tr": "…"}), which is how
 * a retitle in one language keeps the others intact.
 */
class MenuOverlay
{
    use UsesStateStore;

    protected string $path;

    public function __construct(?string $path = null)
    {
        $this->ownFile = $path !== null;
        $this->path = $path ?? storage_path('tardis/menus.json');
    }

    /** @return array<string, array<string, mixed>> */
    public function items(): array
    {
        return $this->read()['items'];
    }

    /** @return array<int, array<string, mixed>> */
    public function custom(): array
    {
        return $this->read()['custom'];
    }

    public function isEmpty(): bool
    {
        $data = $this->read();

        return $data['items'] === [] && $data['custom'] === [];
    }

    /**
     * Change one code-defined item. Unknown keys are ignored; an empty change
     * removes the entry.
     *
     * "parent" is the id of a top-level item to list this one under; the menu
     * applies it only while that item exists and is not a child itself.
     *
     * @param  array<string, mixed>  $changes  hidden, title, order, section, parent
     */
    public function change(string $id, array $changes): void
    {
        $this->changeMany([$id => $changes]);
    }

    /**
     * Change several items in one write, as change() would one by one; a
     * drag that renumbers a whole list then takes the lock once.
     *
     * @param  array<string, array<string, mixed>>  $changes  item id => changes
     */
    public function changeMany(array $changes): void
    {
        $this->update(function (array $data) use ($changes) {
            foreach ($changes as $id => $itemChanges) {
                $data = $this->applyChange($data, (string) $id, $itemChanges);
            }

            return $data;
        });
    }

    /**
     * @param  array{items: array<string, mixed>, custom: array<int, mixed>}  $data
     * @param  array<string, mixed>  $changes
     * @return array{items: array<string, mixed>, custom: array<int, mixed>}
     */
    protected function applyChange(array $data, string $id, array $changes): array
    {
        $entry = $data['items'][$id] ?? [];

        foreach ($changes as $key => $value) {
            match ($key) {
                'hidden' => $value ? $entry['hidden'] = true : $this->forgetKey($entry, 'hidden'),
                'title' => $this->title($value, $entry),
                'section' => is_string($value) && trim($value) !== '' ? $entry['section'] = mb_substr(trim($value), 0, 120) : $this->forgetKey($entry, 'section'),
                'order' => is_numeric($value) ? $entry['order'] = (int) $value : $this->forgetKey($entry, 'order'),
                'parent' => is_string($value) && trim($value) !== '' && trim($value) !== $id ? $entry['parent'] = mb_substr(trim($value), 0, 255) : $this->forgetKey($entry, 'parent'),
                default => null,
            };
        }

        if ($entry === []) {
            unset($data['items'][$id]);
        } else {
            $data['items'][$id] = $entry;
        }

        return $data;
    }

    /**
     * Store a title override, which is either a plain string or a locale map.
     *
     * A map is kept as a map so an administrator retitling an item in one
     * language leaves the other translations alone; dropping to a single
     * string here would quietly replace every locale at once.
     */
    protected function title(mixed $value, array &$entry): void
    {
        if (is_array($value)) {
            $map = [];

            foreach ($value as $locale => $translation) {
                if (! is_scalar($translation)) {
                    continue;
                }

                $translation = mb_substr(trim((string) $translation), 0, 120);

                if ($translation !== '') {
                    $map[(string) $locale] = $translation;
                }
            }

            $map === [] ? $this->forgetKey($entry, 'title') : $entry['title'] = $map;

            return;
        }

        is_string($value) && trim($value) !== ''
            ? $entry['title'] = mb_substr(trim($value), 0, 120)
            : $this->forgetKey($entry, 'title');
    }

    /**
     * Add a link. The url must be http(s) or root-relative; it is rendered as
     * an href, so anything else (javascript:, data:) is refused.
     *
     * @param  array<string, mixed>  $link
     */
    public function addCustom(array $link): string
    {
        $title = trim((string) ($link['title'] ?? ''));
        $url = trim((string) ($link['url'] ?? ''));

        if ($title === '') {
            throw new InvalidArgumentException('A custom menu link needs a title.');
        }

        // The trimmed value is what is stored, so surrounding whitespace from a
        // paste is harmless; "/\host" is "//host" to a browser and is refused.
        if (! SafeUrl::isAllowed($url)) {
            throw new InvalidArgumentException('A custom menu link needs an http(s) or root-relative url.');
        }

        $id = 'custom-'.Str::lower(Str::random(6));
        $link = [
            'id' => $id,
            'title' => mb_substr($title, 0, 120),
            'url' => $url,
            'icon' => $this->icon($link['icon'] ?? null),
            'section' => ($section = trim((string) ($link['section'] ?? ''))) !== '' ? mb_substr($section, 0, 120) : null,
            'order' => (int) ($link['order'] ?? 90),
            'permission' => ($permission = trim((string) ($link['permission'] ?? ''))) !== '' ? $permission : null,
            'new_tab' => (bool) ($link['new_tab'] ?? false),
        ];

        $this->update(function (array $data) use ($link) {
            $data['custom'][] = $link;

            return $data;
        });

        return $id;
    }

    public function removeCustom(string $id): void
    {
        $this->update(function (array $data) use ($id) {
            $data['custom'] = array_values(array_filter($data['custom'], fn (array $link) => ($link['id'] ?? null) !== $id));

            return $data;
        });
    }

    /** Restore the menu code defines. */
    public function reset(): void
    {
        $this->state()->delete($this->path);
    }

    /** A heroicon name (letters, digits, dashes); anything else falls back to a link icon. */
    protected function icon(mixed $icon): string
    {
        $icon = trim((string) $icon);

        if ($icon === '' || preg_match('/^[a-z0-9-]+$/i', $icon) !== 1) {
            return 'heroicon-o-link';
        }

        return str_starts_with($icon, 'heroicon-') ? $icon : 'heroicon-o-'.$icon;
    }

    protected function forgetKey(array &$entry, string $key): void
    {
        unset($entry[$key]);
    }

    /** @return array{items: array<string, array<string, mixed>>, custom: array<int, array<string, mixed>>} */
    protected function read(): array
    {
        return $this->normalize($this->state()->read($this->path));
    }

    /**
     * Change the file under its lock, starting from what is on disk now, so
     * two administrators editing the menu at once both keep their change.
     *
     * @param  callable(array{items: array<string, mixed>, custom: array<int, mixed>}): array{items: array<string, mixed>, custom: array<int, mixed>}  $change
     */
    protected function update(callable $change): void
    {
        $this->state()->update(
            $this->path,
            fn (array $data) => $change($this->normalize($data)),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @param  array<mixed>  $data
     * @return array{items: array<string, array<string, mixed>>, custom: array<int, array<string, mixed>>}
     */
    protected function normalize(array $data): array
    {
        $items = [];

        // Entries saved before 0.2 are keyed by the old route names.
        foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $id => $entry) {
            $items[LegacyNames::menuId((string) $id)] = $entry;
        }

        return [
            'items' => $items,
            // A link written by an older version (or by hand in storage) can
            // still be unsafe; it never reaches a rendered href.
            'custom' => array_values(array_filter(
                is_array($data['custom'] ?? null) ? $data['custom'] : [],
                fn ($link) => is_array($link) && SafeUrl::isAllowed((string) ($link['url'] ?? '')),
            )),
        ];
    }
}
