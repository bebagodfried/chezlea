<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SyncReceiver
{
    /** @param array<string, mixed> $batch
     * @return list<string>
     */
    public function receive(array $batch): array
    {
        return DB::transaction(function () use ($batch): array {
            $source = $batch['source_uuid'];
            DB::table('sync_sources')->insertOrIgnore(['source_uuid' => $source, 'last_sequence' => 0]);
            $cursor   = DB::table('sync_sources')->where('source_uuid', $source)->lockForUpdate()->first();
            $last     = (int) $cursor->last_sequence;
            $accepted = [];
            foreach ($batch['events'] as $event) {
                $hash     = hash('sha256', SyncProtocol::encode($event));
                $existing = DB::table('sync_received_events')->where('source_uuid', $source)->where('event_uuid', $event['event_uuid'])->first();
                if ($existing !== null) {
                    abort_unless((int) $existing->sequence === (int) $event['sequence'] && hash_equals($existing->sha256, $hash), 409);
                } else {
                    abort_unless($event['sequence'] > $last, 409);
                    DB::table('sync_received_events')->insert(['source_uuid' => $source, 'event_uuid' => $event['event_uuid'], 'sequence' => $event['sequence'], 'sha256' => $hash, 'envelope' => SyncProtocol::encode($event), 'received_at' => now()]);
                    DB::table('sync_objects')->updateOrInsert(['source_uuid' => $source, 'object_type' => $event['object']['type'], 'object_uuid' => $event['object']['uuid']], ['sequence' => $event['sequence'], 'data' => SyncProtocol::encode($event['data']), 'occurred_at' => \Carbon\CarbonImmutable::parse($event['occurred_at'])->utc(), 'received_at' => now()]);
                    $last = (int) $event['sequence'];
                }
                $accepted[] = $event['event_uuid'];
            }
            DB::table('sync_sources')->where('source_uuid', $source)->update(['last_sequence' => $last, 'last_received_at' => now()]);

            return $accepted;
        }, 3);
    }
}
