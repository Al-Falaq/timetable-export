<?php

declare(strict_types=1);

namespace AlFalaq\Export\Tabular\Tests;

use PHPUnit\Framework\TestCase;

final class WireFixturesTest extends TestCase
{
    public function testSuccessFixtureUsesTheFrozenEnvelopeAndScheduleRows(): void
    {
        $doc = self::fixture('valid-success.json');

        self::assertSame('alfalaq.schema-envelope', $doc['envelope']);
        self::assertSame('1.0', $doc['envelope_version']);
        self::assertSame('alfalaq.prayer.timetable', $doc['schema']);
        self::assertSame('1.0', $doc['schema_version']);
        self::assertArrayHasKey('display', $doc);
        self::assertCount(10, self::asArray(self::asList($doc['data'])[0]));
    }

    public function testFailureFixturesKeepNullFactsAndRejectAnAddedStatus(): void
    {
        $valid = self::fixture('valid-failure.json');
        $invalid = self::fixture('invalid-status.json');

        $validRow = self::asArray(self::asList($valid['data'])[0]);
        $invalidRow = self::asArray(self::asList($invalid['data'])[0]);
        $validFailure = self::asArray($validRow['failure']);
        $invalidFailure = self::asArray($invalidRow['failure']);

        self::assertSame('alfalaq.batch.row', $valid['schema']);
        self::assertNull($validRow['outcome']);
        self::assertArrayNotHasKey('status', $validFailure);
        self::assertSame('unavailable', $invalidFailure['status']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function fixture(string $name): array
    {
        $raw = file_get_contents(__DIR__ . '/fixtures/' . $name);
        self::assertIsString($raw);

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param mixed $value Candidate object node.
     * @return array<string, mixed> Narrowed object node.
     */
    private static function asArray(mixed $value): array
    {
        self::assertIsArray($value);

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param mixed $value Candidate list node.
     * @return list<mixed> Narrowed list node.
     */
    private static function asList(mixed $value): array
    {
        self::assertIsArray($value);

        /** @var list<mixed> $value */
        return $value;
    }
}
