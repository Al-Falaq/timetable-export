# al-falaq/timetable-export

[![CI](https://github.com/Al-Falaq/timetable-export/actions/workflows/ci.yml/badge.svg)](https://github.com/Al-Falaq/timetable-export/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/al-falaq/timetable-export.svg)](https://packagist.org/packages/al-falaq/timetable-export)
[![Total Downloads](https://img.shields.io/packagist/dt/al-falaq/timetable-export.svg)](https://packagist.org/packages/al-falaq/timetable-export)
[![PHP Version](https://img.shields.io/packagist/php-v/al-falaq/timetable-export.svg)](https://www.php.net/)
[![License](https://img.shields.io/github/license/Al-Falaq/timetable-export.svg)](LICENSE)

Deterministic CSV/JSON timetable export over
[al-falaq/al-falaq](https://github.com/Al-Falaq/al-falaq) P1.6 schemas.

Where `al-falaq/ics-export` produces a calendar file for calendar apps, this
package produces **data**: a spreadsheet-style CSV or a JSON document that
programs consume. It is a pure writer — no clock, no I/O, no astronomy. The
caller computes the schedules and writes the returned string.

## Installation

```sh
composer require al-falaq/timetable-export
```

Requires PHP 8.2+ and `al-falaq/al-falaq` on the `^0.6.0` line. The package
declares its own SemVer (`0.1.0`) and the core range it supports; it does not
change core behavior or add a core dependency.

`al-falaq/locale` is an optional, suggested label source for the human
`summary` column. Machine columns never use it.

## JSON

```php
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocalDateContext;
use AlFalaq\Export\Tabular\JsonWriter;

$date = CivilDate::fromYmd(2026, 12, 14);
$schedule = PrayerTimesCalculator::default()->calculate(
    Coordinates::fromDegrees(3.1390, 101.6869),
    $date,
    CalculationMethod::JAKIM->defaultParameters(),
);

$json = JsonWriter::default()->write(
    [$schedule],
    LocalDateContext::fromZone('Asia/Kuala_Lumpur', $date),
);
file_put_contents('timetable.json', $json); // I/O belongs to the caller.
```

The output is core's `SchemaSerializer` envelope verbatim: `envelope`,
`envelope_version`, `schema`, `schema_version`, an optional `display` (only
when a `LocalDateContext` was supplied), and `data`. A schedule list uses the
frozen `alfalaq.prayer.timetable` schema, **not** `alfalaq.prayer.schedule`.
Each schedule payload is the untouched `PrayerSchedule::toArray()` result.

`writePayload()` wraps any core `SerializesToSchema` value with the same
envelope; a failed batch row, for example, keeps `outcome: null` and a `failure`
fact, and a `null` fact is never replaced by an empty string.

## CSV

```php
use AlFalaq\Export\Tabular\CsvWriter;

// Unlike the JSON example, CSV reads status/provenance from an outcome.
$outcome = PrayerTimesCalculator::default()->calculateWithMetadata(
    Coordinates::fromDegrees(3.1390, 101.6869),
    $date,
    CalculationMethod::JAKIM->defaultParameters(),
);

$csv = CsvWriter::default()->write([$outcome], $context);
file_put_contents('timetable.csv', $csv); // I/O belongs to the caller.
```

Each outcome supplies its own row date from its metadata, so a multi-day list
of outcomes is labelled correctly without a separate date argument.

The header is fixed and every row has the same 11 columns:

```
date,prayer,time_utc,zone,status,warning_codes,schema_id,schema_version,source_ids,display_zone,summary
```

- Status, warning codes and source ids are read from the outcome's own
  metadata — never hard-coded.
- ISO dates, enum keys, units, statuses and machine ids stay locale-neutral.
  An optional `FormatsLabels` (via `->with()`) may fill **only** the final
  `summary` column; without one the cell is empty, never a shorter row.
  Unknown label keys fall back unchanged.
- Cells containing a comma, quote or newline are quoted per RFC 4180.

## Wire fixtures

`tests/fixtures/` holds three checked-in P1.6 envelopes: a valid timetable, a
valid failure row (`alfalaq.batch.row`) and an otherwise-identical failure row
with an added `status` fact. `composer fixtures` runs
`tools/validate_fixtures.php`, which checks the wrapper keys, that `null`
facts stay `null`, and that only the deliberately invalid fixture carries a
`status`. `alfalaq.batch.row` failure rows carry no `status`: `unavailable`
remains a documentation state, not a successful outcome.

## Ownership

`al-falaq/timetable-export` is maintained by the **Al-Falaq maintainers** (MIT,
same license as the package). It is an optional first-party package in
**external scope**: its `AlFalaq\Export\Tabular\*` namespace stays
`reserved`/`external` in the core API inventory, it has no core SemVer impact,
and it owns its own release tag and CI. Core PR 10 documents the external
identity later; the core repository is not modified by this package.

## Development

```sh
composer install
composer ci
```

`composer ci` runs strict manifest validation, PHP lint, PER style check,
PHPStan max + strict rules, the wire-fixture validator and the PHPUnit suite.
`composer.lock` is not committed (this is a library). CI runs the suite on
PHP 8.2, 8.3 and 8.4.
