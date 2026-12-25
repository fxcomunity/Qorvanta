<?php

namespace Tests\Unit;

use App\Support\HermesSchema;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class HermesSchemaTest extends TestCase
{
    public function test_accepts_valid_postgres_schema_identifiers(): void
    {
        $this->assertSame('hermes', HermesSchema::validateName('hermes'));
        $this->assertSame('hermes_staging_1', HermesSchema::validateName(' hermes_staging_1 '));
    }

    public function test_rejects_unsafe_schema_identifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HermesSchema::validateName('hermes; DROP SCHEMA public; --');
    }
}
