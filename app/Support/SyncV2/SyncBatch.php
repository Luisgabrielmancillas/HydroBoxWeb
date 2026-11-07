<?php

namespace App\Support\SyncV2;

use App\Support\SyncV1\SyncBatch as LegacyBatch;
use App\Support\SyncV1\SyncContractException;
use Ramsey\Uuid\Uuid;

/** Explicit envelope v2; legacy event validation and identities stay unchanged. */
final class SyncBatch
{
    private const EVENT_KEYS = ['event_uuid', 'event_type', 'payload_version', 'source_key', 'source_sequence',
        'occurred_at', 'aggregate_type', 'aggregate_key', 'correlation_uuid', 'causation_uuid', 'payload'];

    public static function batchUuidFor(string $deviceKey, array $eventUuids): string
    {
        LegacyBatch::batchUuidFor($deviceKey, $eventUuids); // Exact existing key/UUID/list constraints.

        return Uuid::uuid5(Uuid::NAMESPACE_URL, "hydrobox-sync-batch-v2:{$deviceKey}:".implode(',', $eventUuids))->toString();
    }

    public static function validateEnvelope(array $batch, ?string $expectedDeviceKey = null): void
    {
        if (($batch['payload_version'] ?? null) !== 2 || ! is_string($batch['device_key'] ?? null)
            || ! is_array($batch['events'] ?? null) || ! array_is_list($batch['events'])) {
            self::invalid('An explicit Sync v2 envelope is required.');
        }
        $ids = array_map(fn ($event) => is_array($event) ? ($event['event_uuid'] ?? null) : null, $batch['events']);
        // Validate only a copy with the exact legacy envelope rules. No wire conversion/fallback.
        $legacyId = LegacyBatch::batchUuidFor($batch['device_key'], $ids);
        LegacyBatch::validateEnvelope(array_replace($batch, ['payload_version' => 1, 'batch_uuid' => $legacyId]), $expectedDeviceKey);
        if (! is_string($batch['batch_uuid'] ?? null)
            || ! hash_equals(self::batchUuidFor($batch['device_key'], $ids), $batch['batch_uuid'])) {
            self::invalid('Sync v2 batch_uuid does not match its ordered event identities.');
        }
    }

    public static function validateSingleEvent(array $event, string $deviceKey): void
    {
        if (($event['event_type'] ?? null) !== AutomationOmission::EVENT_TYPE) {
            LegacyBatch::validateSingleEvent($event, $deviceKey);

            return;
        }
        $keys = array_keys($event);
        $expected = self::EVENT_KEYS;
        sort($keys);
        sort($expected);
        if ($keys !== $expected || ! in_array($event['payload_version'] ?? null, [1, 2], true)) {
            self::invalid('Invalid logical omission envelope.');
        }
        LegacyBatch::batchUuidFor($deviceKey, [$event['event_uuid']]);
        if ($event['source_key'] !== $deviceKey) {
            throw new SyncContractException('sync.identity_mismatch', 'Sync event source_key does not match device.');
        }
        if (! is_int($event['source_sequence']) || $event['source_sequence'] < 1
            || $event['source_sequence'] > 9223372036854775807) {
            self::invalid('source_sequence is outside the supported range.');
        }
        if ($event['payload_version'] === 2) {
            if (PolicyAutomationOmission::supports($event['payload']['reason'] ?? null)) {
                PolicyAutomationOmission::validate($event['payload']);
            } else {
                TimedAutomationOmission::validate($event['payload']);
            }
        } else {
            AutomationOmission::validate($event['payload']);
        }
        $body = $event['payload'];
        if ($event['aggregate_type'] !== 'automation_execution' || $event['aggregate_key'] !== $body['execution_uuid']
            || $event['occurred_at'] !== $body['decided_at'] || $event['correlation_uuid'] !== ($body['winner_command_uuid'] ?? null)
            || $event['causation_uuid'] !== null) {
            self::invalid('Omission envelope does not bind its original resolution.');
        }
    }

    public static function validate(array $batch, ?string $expectedDeviceKey = null): void
    {
        self::validateEnvelope($batch, $expectedDeviceKey);
        $previous = 0;
        foreach ($batch['events'] as $event) {
            self::validateSingleEvent($event, $batch['device_key']);
            if ($event['source_sequence'] <= $previous) {
                throw new SyncContractException('sync.sequence_conflict', 'source_sequence must be strictly increasing.');
            }
            $previous = $event['source_sequence'];
        }
    }

    private static function invalid(string $message): never
    {
        throw new SyncContractException('sync.payload_invalid', $message);
    }
}
