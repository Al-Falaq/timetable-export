<?php

declare(strict_types=1);

namespace AlFalaq\Export\Tabular\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\Contracts\SerializesToSchema;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocalDateContext;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\SchemaId;
use AlFalaq\Export\Tabular\JsonWriter;
use PHPUnit\Framework\TestCase;

final class JsonWriterTest extends TestCase
{
    public function testEnvelopeIsTheShippedWrapperVerbatim(): void
    {
        $schedule = self::schedule();
        $context = LocalDateContext::fromZone('Asia/Kuala_Lumpur', CivilDate::fromYmd(2026, 12, 14));

        $decoded = self::decode(JsonWriter::default()->write([$schedule], $context));

        self::assertSame('alfalaq.schema-envelope', $decoded['envelope']);
        self::assertSame('1.0', $decoded['envelope_version']);
        self::assertSame('alfalaq.prayer.timetable', $decoded['schema']);
        self::assertSame('1.0', $decoded['schema_version']);
        $display = self::asArray($decoded['display']);
        $data = self::asList($decoded['data']);

        self::assertSame('Asia/Kuala_Lumpur', $display['zone']);
        self::assertSame('2026-12-14', $display['local_date']);
        self::assertSame('midnight', $display['rollover']);
        self::assertSame($schedule->toArray(), $data[0]);
        self::assertCount(6, $decoded);
    }

    public function testNoContextOmitsDisplayAndMultipleSchedulesKeepOrder(): void
    {
        $first = self::schedule();
        $second = self::schedule();

        $decoded = self::decode(JsonWriter::default()->write([$first, $second]));

        $data = self::asList($decoded['data']);

        self::assertArrayNotHasKey('display', $decoded);
        self::assertCount(2, $data);
        self::assertSame($first->toArray(), $data[0]);
        self::assertSame($second->toArray(), $data[1]);
    }

    public function testNullFactsStayNullAndFailureCarriesNoStatus(): void
    {
        $failure = new class implements SerializesToSchema {
            public function schemaId(): SchemaId
            {
                return new SchemaId('alfalaq.batch.row', '1.0');
            }

            /**
             * @return list<array<string, mixed>>
             */
            public function toArray(): array
            {
                return [[
                    'date' => '2025-03-01',
                    'coordinates' => ['latitude' => 78.0, 'longitude' => 15.0],
                    'outcome' => null,
                    'failure' => [
                        'exception' => 'AlFalaq\\AlFalaq\\Prayer\\Exceptions\\UndefinedScheduleException',
                        'polar_rule' => 'nearest_latitude',
                    ],
                ]];
            }
        };

        $decoded = self::decode(JsonWriter::default()->writePayload($failure));

        $data = self::asList($decoded['data']);
        $row = self::asArray($data[0]);
        $failureFact = self::asArray($row['failure']);

        self::assertSame('alfalaq.batch.row', $decoded['schema']);
        self::assertNull($row['outcome']);
        self::assertArrayNotHasKey('status', $failureFact);
    }

    public function testOutputIsByteIdenticalAcrossRuns(): void
    {
        $writer = JsonWriter::default();
        $schedules = [self::schedule()];
        $context = LocalDateContext::fromZone('UTC', CivilDate::fromYmd(2026, 12, 14));

        self::assertSame($writer->write($schedules, $context), $writer->write($schedules, $context));
    }

    private static function schedule(): PrayerSchedule
    {
        return PrayerTimesCalculator::default()->calculate(
            Coordinates::fromDegrees(3.1390, 101.6869),
            CivilDate::fromYmd(2026, 12, 14),
            CalculationMethod::JAKIM->defaultParameters(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $json): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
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
