<?php

declare(strict_types=1);

// tools/validate_fixtures.php — checks the checked-in P1.6 wire fixtures.

$globbed = glob(__DIR__ . '/../tests/fixtures/*.json');
$files = $globbed === false ? [] : $globbed;

if (count($files) !== 3) {
    fwrite(STDERR, sprintf("Expected 3 wire fixtures, found %d.\n", count($files)));
    exit(1);
}

$allowedSchemas = ['alfalaq.prayer.timetable', 'alfalaq.prayer.outcome', 'alfalaq.batch.row'];

foreach ($files as $file) {
    $raw = file_get_contents($file);

    if ($raw === false) {
        fwrite(STDERR, sprintf("%s: cannot read fixture\n", basename($file)));
        exit(1);
    }

    $doc = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    if (! is_array($doc)) {
        fwrite(STDERR, sprintf("%s: fixture is not an object\n", basename($file)));
        exit(1);
    }

    foreach (['envelope', 'envelope_version', 'schema', 'schema_version', 'data'] as $key) {
        if (! array_key_exists($key, $doc)) {
            fwrite(STDERR, sprintf("%s: missing envelope key %s\n", basename($file), $key));
            exit(1);
        }
    }

    if ($doc['envelope'] !== 'alfalaq.schema-envelope'
        || $doc['envelope_version'] !== '1.0'
        || ! is_string($doc['schema'])
        || ! in_array($doc['schema'], $allowedSchemas, true)
        || ! is_array($doc['data'])) {
        fwrite(STDERR, sprintf("%s: invalid wrapper\n", basename($file)));
        exit(1);
    }

    // Timetable payloads are lists; a batch row payload is one object.
    $rows = array_is_list($doc['data']) ? $doc['data'] : [$doc['data']];

    foreach ($rows as $row) {
        if (! is_array($row)) {
            fwrite(STDERR, sprintf("%s: data row is not an object\n", basename($file)));
            exit(1);
        }

        // A null fact must stay null, never become an empty string.
        if (array_key_exists('outcome', $row) && $row['outcome'] === '') {
            fwrite(STDERR, sprintf("%s: null fact serialized as empty string\n", basename($file)));
            exit(1);
        }
    }

    $first = $rows[0] ?? null;
    $failure = is_array($first) && isset($first['failure']) && is_array($first['failure'])
        ? $first['failure']
        : null;
    $hasStatus = $failure !== null && array_key_exists('status', $failure);
    $expectedInvalid = str_contains(basename($file), 'invalid');

    if ($hasStatus !== $expectedInvalid) {
        fwrite(STDERR, sprintf("%s: unexpected status key state\n", basename($file)));
        exit(1);
    }

    echo basename($file) . ": OK\n";
}
