<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Validates and provides the PostgreSQL schema identifier used by Hermes.
 */
final class HermesSchema
{
    public const DEFAULT_SCHEMA = 'hermes';

    /**
     * Validate a PostgreSQL schema identifier to prevent SQL injection.
     */
    public static function validateName(string $schema): string
    {
        $trimmed = trim($schema);

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/', $trimmed)) {
            throw new InvalidArgumentException("Invalid PostgreSQL schema name [{$schema}].");
        }

        return $trimmed;
    }

    /**
     * Return the validated schema name configured for Hermes.
     */
    public static function name(): string
    {
        return self::validateName((string) config('hermes.schema', self::DEFAULT_SCHEMA));
    }
}
