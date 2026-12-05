<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Support\Str;
use Stringable;

/**
 * The text a BREAD list cell shows, once the field definition's two list-only
 * display keys have been applied:
 *
 *  - strip_tags (bool): drop the HTML tags, decode the entities and collapse
 *    the whitespace, so a rich_text / markdown / textarea column reads as
 *    text instead of a wall of markup;
 *  - display_length (positive int): clip to at most that many characters,
 *    Str::limit style, with an ellipsis. Invalid values are ignored.
 *
 * Only the list reads these keys: the read page, the CSV/XLSX export and the
 * API keep the full stored value, which is why this does not live inside
 * Formfield::browse() — the exporter calls browse() too.
 *
 * A clipped cell carries the text the clipping dropped in ->title, so the
 * full value can still be read on hover.
 */
final class ListCell
{
    public function __construct(
        public readonly mixed $text,
        public readonly ?string $title = null,
    ) {}

    /**
     * Build the cell a field definition shows for a value. Without the two
     * keys the value comes back untouched, so a field that predates them
     * renders exactly as before.
     *
     * @param  array<string, mixed>  $field
     */
    public static function make(mixed $shown, array $field): self
    {
        $strip = ! empty($field['strip_tags']);
        $length = self::length($field['display_length'] ?? null);

        if (! $strip && $length === null) {
            return new self($shown);
        }

        if (! is_scalar($shown) && ! $shown instanceof Stringable) {
            return new self($shown);
        }

        $text = (string) $shown;

        if ($text === '') {
            return new self($shown);
        }

        if ($strip) {
            $text = self::plainText($text);
        }

        $title = null;

        if ($length !== null && mb_strwidth($text, 'UTF-8') > $length) {
            $title = $text;
            $text = Str::limit($text, $length, '…');
        }

        return new self($text, $title);
    }

    /**
     * display_length as a positive int, or null when the definition carries
     * nothing usable: the list then ignores it, as it does for 0, negatives
     * and values that are not numbers.
     */
    private static function length(mixed $value): ?int
    {
        if (is_bool($value) || ! is_numeric($value)) {
            return null;
        }

        $length = (int) $value;

        return $length > 0 ? $length : null;
    }

    /**
     * The readable text of an HTML fragment. Tags come off before the
     * entities decode, so escaped markup (&lt;b&gt;) survives as visible
     * text instead of being stripped as a tag; then whitespace — the
     * newlines between block tags included — collapses into single spaces.
     */
    private static function plainText(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
