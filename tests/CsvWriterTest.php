<?php

declare(strict_types=1);

namespace AlFalaq\Export\Tabular\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\Contracts\FormatsLabels;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocaleId;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocalDateContext;
use AlFalaq\Export\Tabular\CsvWriter;
use PHPUnit\Framework\TestCase;

final class CsvWriterTest extends TestCase
{
    public function testStatusAndProvenanceComeFromMetadataAndMachineColumnsStayNeutral(): void
    {
        $date = CivilDate::fromYmd(2026, 12, 14);
        $outcome = self::outcome($date);
        $meta = $outcome->toArray()['metadata'];

        /** @var array{status: string, warnings: list<array{code: string}>, sources: list<array{id: string}>} $meta */
        $context = LocalDateContext::fromZone('Asia/Kuala_Lumpur', $date);

        $csv = CsvWriter::default()->with(self::formatter('ar', static fn(string $key): string => 'ال' . $key))
            ->write([$outcome], $context);
        $lines = explode("\n", trim($csv));
        $cells = explode(',', $lines[1]);

        self::assertStringStartsWith(
            'date,prayer,time_utc,zone,status,warning_codes,schema_id,schema_version,source_ids,display_zone,summary',
            $csv,
        );
        self::assertCount(11, explode(',', $lines[0]));
        self::assertCount(11, $cells);
        self::assertStringContainsString('2026-12-14,fajr,', $csv);
        self::assertSame('2026-12-14', $cells[0]);
        self::assertSame('imsak', $cells[1]);
        self::assertSame('UTC', $cells[3]);
        self::assertSame($meta['status'], $cells[4]);
        self::assertSame('alfalaq.prayer.outcome', $cells[6]);
        self::assertSame('1.0', $cells[7]);
        self::assertSame('Asia/Kuala_Lumpur', $cells[9]);
        self::assertSame('الimsak', $cells[10]);
        self::assertStringContainsString(implode(' ', array_column($meta['sources'], 'id')), $csv);
    }

    public function testAbsentFormatterLeavesSummaryEmptyWithoutShorteningTheRow(): void
    {
        $date = CivilDate::fromYmd(2026, 12, 14);
        $context = LocalDateContext::fromZone('UTC', $date);

        $csv = CsvWriter::default()->write([self::outcome($date)], $context);
        $lines = explode("\n", trim($csv));
        $cells = explode(',', $lines[1]);

        self::assertCount(11, explode(',', $lines[0]));
        self::assertCount(11, $cells);
        self::assertSame('', $cells[10]);
    }

    public function testFormatterCellsAreRfc4180EscapedAndOutputIsDeterministic(): void
    {
        $date = CivilDate::fromYmd(2026, 12, 14);
        $writer = CsvWriter::default()
            ->with(self::formatter('en', static fn(string $key): string => 'a,b"c'));

        $first = $writer->write([self::outcome($date)]);
        $second = $writer->write([self::outcome($date)]);

        self::assertSame($first, $second);
        self::assertStringContainsString('"a,b""c"', $first);
    }

    public function testEachOutcomeUsesItsOwnDateAcrossMultipleDays(): void
    {
        $outcomes = [
            self::outcome(CivilDate::fromYmd(2026, 12, 14)),
            self::outcome(CivilDate::fromYmd(2026, 12, 15)),
        ];

        $rows = explode("\n", trim(CsvWriter::default()->write($outcomes)));

        self::assertCount(21, $rows);
        self::assertSame('2026-12-14', explode(',', $rows[1])[0]);
        self::assertSame('2026-12-15', explode(',', $rows[11])[0]);
    }

    public function testWarningAndProvenanceCellsCarryRealMetadataValues(): void
    {
        $outcome = PrayerTimesCalculator::default()->calculateWithMetadata(
            Coordinates::fromDegrees(78.0, 15.0),
            CivilDate::fromYmd(2025, 1, 15),
            CalculationMethod::JAKIM->defaultParameters(),
        );

        $cells = explode(',', explode("\n", trim(CsvWriter::default()->write([$outcome])))[1]);

        self::assertSame('2025-01-15', $cells[0]);
        self::assertSame('fallback_applied', $cells[4]);
        self::assertSame('polar_fallback_applied', $cells[5]);
        self::assertSame(
            'prayer.high-latitude.middle_of_night prayer.isha.angle prayer.maghrib.interval prayer.method.jakim prayer.polar.nearest_latitude solar.mean-meeus',
            $cells[8],
        );
    }

    /**
     * @param \Closure(string): string $label
     */
    private static function formatter(string $language, \Closure $label): FormatsLabels
    {
        return new class ($language, $label) implements FormatsLabels {
            /**
             * @param \Closure(string): string $label
             */
            public function __construct(
                private readonly string $language,
                private readonly \Closure $label,
            ) {}

            public function locale(): LocaleId
            {
                return LocaleId::fromString($this->language);
            }

            public function direction(): string
            {
                return $this->language === 'ar' ? 'rtl' : 'ltr';
            }

            public function number(int|float $value): string
            {
                return (string) $value;
            }

            public function label(string $domain, string $key): string
            {
                return ($this->label)($key);
            }
        };
    }

    private static function outcome(CivilDate $date): \AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome
    {
        return PrayerTimesCalculator::default()->calculateWithMetadata(
            Coordinates::fromDegrees(3.1390, 101.6869),
            $date,
            CalculationMethod::JAKIM->defaultParameters(),
        );
    }

}
