<?php

declare(strict_types=1);

namespace Tardis\Bread;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tardis\Support\Translation;
use Throwable;

/**
 * Resolves the options of a select, select_multiple or radio field from the
 * BREAD's own model, the way Voyager 1 did: a public {camelName}List() method
 * (field "post_status" => postStatusList()) returns the value => label list.
 *
 * The method is resolved once per field per request and replaces the static
 * `options` before any runtime path sees the definition, so the form, the
 * validation rules, the list/read labels, the API and the CSV agree. Every
 * failure is contained: an absent, non-public, throwing or unusable method
 * keeps the static options and logs a warning instead of breaking the page.
 */
class FieldOptions
{
    /**
     * Definition key the resolved fields carry so consumers know the options
     * came from the model (display and validation behave differently from
     * static options). It lives only in BreadDefinition::toDisplayArray();
     * the stored definition never gains it.
     */
    public const MODEL_KEY = '_tardis_model_options';

    /** @var array<int, string> */
    public const TYPES = ['select', 'select_multiple', 'radio'];

    /** @var array<string, array<int|string, string>|null> */
    protected array $resolved = [];

    /** Whether this field type takes its options from a model method. */
    public function supports(array $field): bool
    {
        return in_array($field['type'] ?? null, self::TYPES, true);
    }

    /** Whether the runtime field came from a model list method. */
    public static function fromModel(array $field): bool
    {
        return ($field[self::MODEL_KEY] ?? false) === true;
    }

    /**
     * The options the model method returns, or null when the field keeps its
     * static options.
     *
     * @param  array<string, mixed>  $field
     * @return array<int|string, string>|null
     */
    public function resolve(string $modelClass, array $field): ?array
    {
        $name = $field['name'] ?? null;

        if (! is_string($name) || $name === '' || ! $this->supports($field)) {
            return null;
        }

        $method = Str::camel($name).'List';
        $key = $modelClass.'|'.$method;

        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        $options = $this->call($modelClass, $method);

        $this->resolved[$key] = $options;

        return $options;
    }

    /**
     * @return array<int|string, string>|null
     */
    protected function call(string $modelClass, string $method): ?array
    {
        if (! BreadDefinition::isModelClass($modelClass) || ! method_exists($modelClass, $method)) {
            return null;
        }

        try {
            $reflection = new ReflectionMethod($modelClass, $method);

            // Only the exact public instance method is ever called; a private,
            // protected or static method with the same name is ignored.
            if (! $reflection->isPublic() || $reflection->isStatic()) {
                return null;
            }

            $result = (new $modelClass)->{$method}();
            $options = $this->normalize($result);

            if ($options === null) {
                $this->warn($modelClass, $method, 'returned '.get_debug_type($result).' instead of an array, list or Collection of choices');
            }

            return $options;
        } catch (Throwable $e) {
            $this->warn($modelClass, $method, $e->getMessage());

            return null;
        }
    }

    /**
     * An associative array keeps its keys as values; a plain list uses each
     * value as both key and label. Collection is unwrapped first. Labels go
     * through the same resolution as any other BREAD label, so a translation
     * key or locale map works.
     *
     * @return array<int|string, string>|null
     */
    protected function normalize(mixed $value): ?array
    {
        if ($value instanceof Collection) {
            $value = $value->all();
        }

        if (! is_array($value)) {
            return null;
        }

        $options = [];

        if (array_is_list($value)) {
            foreach ($value as $item) {
                if (! is_scalar($item)) {
                    return null;
                }

                $options[(string) $item] = Translation::label($item);
            }

            return $options;
        }

        foreach ($value as $key => $label) {
            if (! is_scalar($label) && ! is_array($label)) {
                return null;
            }

            $options[$key] = Translation::label($label);
        }

        return $options;
    }

    protected function warn(string $modelClass, string $method, string $reason): void
    {
        Log::warning('BREAD model option method could not be used; keeping the static options.', [
            'model' => $modelClass,
            'method' => $method,
            'reason' => $reason,
        ]);
    }
}
