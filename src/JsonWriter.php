<?php

declare(strict_types=1);

namespace AlFalaq\Export\Tabular;

use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\Contracts\SerializesToSchema;
use AlFalaq\AlFalaq\SharedKernel\Services\SchemaSerializer;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LocalDateContext;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\SchemaId;

/**
 * JSON writer: one shipped envelope around untouched payloads.
 *
 * The wrapper comes from core's SchemaSerializer, so `data` is the payload's
 * own `toArray()` result verbatim. No clock, no I/O and no astronomy here —
 * the caller already computed the schedules.
 */
final class JsonWriter
{
    private function __construct(private readonly SchemaSerializer $serializer) {}

    /**
     * Default writer using the core serializer.
     *
     * @return self Ready writer.
     */
    public static function default(): self
    {
        return new self(SchemaSerializer::default());
    }

    /**
     * Wrap a list of schedules as the frozen `alfalaq.prayer.timetable` payload.
     *
     * @param list<PrayerSchedule> $schedules Computed days, in calendar order.
     * @param LocalDateContext|null $context Optional caller civil-time context; emits `display` outside `data`.
     * @return string Deterministic pretty-printed JSON.
     */
    public function write(array $schedules, ?LocalDateContext $context = null): string
    {
        $payloads = [];

        foreach ($schedules as $schedule) {
            $payloads[] = $schedule->toArray();
        }

        $timetable = new class ($payloads) implements SerializesToSchema {
            /**
             * @param list<array<string, string>> $payloads
             */
            public function __construct(private readonly array $payloads) {}

            /**
             * Frozen timetable payload identity.
             *
             * @return SchemaId `alfalaq.prayer.timetable` at `1.0`.
             */
            public function schemaId(): SchemaId
            {
                return new SchemaId('alfalaq.prayer.timetable', '1.0');
            }

            /**
             * The untouched schedule list.
             *
             * @return list<array<string, string>> Schedule payloads in input order.
             */
            public function toArray(): array
            {
                return $this->payloads;
            }
        };

        return $this->writePayload($timetable, $context);
    }

    /**
     * Wrap any schema-bearing payload in the same canonical envelope.
     *
     * @param SerializesToSchema $payload Payload that owns its schema id and `toArray()`.
     * @param LocalDateContext|null $context Optional caller civil-time context.
     * @return string Deterministic pretty-printed JSON.
     */
    public function writePayload(SerializesToSchema $payload, ?LocalDateContext $context = null): string
    {
        return json_encode(
            $this->serializer->wrap($payload, $context),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT,
        );
    }
}
