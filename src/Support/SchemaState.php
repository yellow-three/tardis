<?php

declare(strict_types=1);

namespace Tardis\Support;

use Illuminate\Support\Facades\Schema;

/**
 * The tables that exist in a connection, read once per request.
 *
 * Panels probe several Tardis tables on every request (role tables, 2FA,
 * notifications); this answers those probes from a single table listing
 * instead of one information_schema query each. It is scoped to the request,
 * so a worker sees a fresh listing, and it forgets itself when migrations run.
 */
class SchemaState
{
    /** @var array<string, list<string>> */
    protected array $tables = [];

    public function hasTable(string $table, ?string $connection = null): bool
    {
        $key = $connection ?? (string) config('database.default');

        if (! array_key_exists($key, $this->tables)) {
            $this->tables[$key] = array_values(Schema::connection($connection)->getTableListing(schemaQualified: false));
        }

        $tables = $this->tables[$key];

        if (in_array($table, $tables, true)) {
            return true;
        }

        $prefix = Schema::connection($connection)->getConnection()->getTablePrefix();
        $prefixed = $prefix.$table;

        return $prefixed !== $table && in_array($prefixed, $tables, true);
    }

    /** Forget the cached listing (after migrations, or for tests that create tables). */
    public function forget(?string $connection = null): void
    {
        if ($connection === null) {
            $this->tables = [];

            return;
        }

        unset($this->tables[$connection]);
    }
}
