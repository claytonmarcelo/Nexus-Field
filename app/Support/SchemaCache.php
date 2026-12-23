<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Cache curto de introspecção de schema (`INFORMATION_SCHEMA`) para evitar
 * round-trips extras ao banco remoto (TiDB Cloud) em cada requisição.
 */
final class SchemaCache
{
    /** @var array<string, bool> */
    private static array $tables = [];

    /** @var array<string, bool> */
    private static array $columns = [];

    private const TTL_SECONDS = 600;

    public static function hasTable(string $table): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable($table);
        }

        if (array_key_exists($table, self::$tables)) {
            return self::$tables[$table];
        }

        try {
            return self::$tables[$table] = (bool) Cache::remember(
                'schema:table:v1:'.$table,
                self::TTL_SECONDS,
                static fn (): bool => Schema::hasTable($table),
            );
        } catch (\Throwable) {
            return self::$tables[$table] = Schema::hasTable($table);
        }
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasColumn($table, $column);
        }

        $key = $table.'.'.$column;
        if (array_key_exists($key, self::$columns)) {
            return self::$columns[$key];
        }

        try {
            return self::$columns[$key] = (bool) Cache::remember(
                'schema:col:v1:'.$key,
                self::TTL_SECONDS,
                static fn (): bool => Schema::hasColumn($table, $column),
            );
        } catch (\Throwable) {
            return self::$columns[$key] = Schema::hasColumn($table, $column);
        }
    }

    public static function forgetAll(): void
    {
        self::$tables = [];
        self::$columns = [];
    }
}
