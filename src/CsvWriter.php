<?php

declare(strict_types=1);

namespace AlFalaq\Export\Tabular;

use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\SharedKernel\Contracts\FormatsLabels;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocalDateContext;

/**
 * CSV writer: rows derive from P1.6 outcome metadata, never from constants.
 *
 * Machine columns (ISO dates, enum keys, units, statuses and provenance ids)
 * stay locale-neutral. A caller formatter may fill only the final `summary`
 * column; an empty cell keeps every row at the fixed 11-column width.
 */
final class CsvWriter
{
    /** Fixed 11-column contract; `summary` is always present. */
    private const HEADER = 'date,prayer,time_utc,zone,status,warning_codes,schema_id,schema_version,source_ids,display_zone,summary';

    private function __construct(private readonly ?FormatsLabels $formatter) {}

    /**
     * Default writer without a formatter: `summary` cells are empty.
     *
     * @return self Ready writer.
     */
    public static function default(): self
    {
        return new self(null);
    }

    /**
     * Inject a formatter for the optional summary column only.
     *
     * @param FormatsLabels $formatter Label source for `summary`.
     * @return self New writer; this instance is unchanged.
     */
    public function with(FormatsLabels $formatter): self
    {
        return new self($formatter);
    }

    /**
     * Render one row per prayer in each outcome, in schedule order.
     *
     * Each row's date comes from that outcome's own metadata, so a multi-day
     * list cannot mislabel later days with the first day's date.
     *
     * @param list<PrayerCalculationOutcome> $outcomes One per day, in order.
     * @param LocalDateContext|null $context Optional caller civil-time context for `display_zone`.
     * @return string Deterministic LF-terminated CSV text.
     * @throws ValidationException When an outcome has no usable requested date.
     */
    public function write(array $outcomes, ?LocalDateContext $context = null): string
    {
        $lines = [self::HEADER];

        foreach ($outcomes as $outcome) {
            $meta = $outcome->toArray()['metadata'];

            /** @var array{status: string, warnings: list<array{code: string}>, sources: list<array{id: string}>, input: array{date: string}} $meta */
            $date = $meta['input']['date'] ?? null;

            if (! is_string($date)) {
                throw new ValidationException('CSV outcome metadata must carry its requested input date.');
            }

            $warnings = implode(' ', array_column($meta['warnings'], 'code'));
            $sources = implode(' ', array_column($meta['sources'], 'id'));

            foreach ($outcome->result->toArray() as $prayer => $instant) {
                $row = [
                    $date,
                    (string) $prayer,
                    (string) $instant,
                    'UTC',
                    (string) $meta['status'],
                    $warnings,
                    'alfalaq.prayer.outcome',
                    '1.0',
                    $sources,
                    $context?->zone->getName() ?? '',
                    $this->formatter?->label('prayer', (string) $prayer) ?? '',
                ];

                $lines[] = implode(',', array_map(self::escapeCell(...), $row));
            }
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Quote a cell per RFC 4180 when it contains a delimiter, quote or newline.
     *
     * @param string $cell Raw cell value.
     * @return string CSV-safe cell value.
     */
    private static function escapeCell(string $cell): string
    {
        if (strpbrk($cell, ",\"\r\n") === false) {
            return $cell;
        }

        return '"' . str_replace('"', '""', $cell) . '"';
    }
}
