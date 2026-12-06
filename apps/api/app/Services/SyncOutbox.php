<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementSynchronisation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class SyncOutbox
{
    /** @param array<string, mixed> $payload */
    public static function record(string $type, Model $model, array $payload = [], ?int $actorId = null): EvenementSynchronisation
    {
        return DB::transaction(function () use ($type, $model, $payload, $actorId): EvenementSynchronisation {
            $uuid   = $model->getAttribute('uuid');
            $source = Setting::query()->where('key', 'sync_source_uuid')->value('value');
            if (! is_string($uuid) || ! Str::isUuid($uuid) || ! is_string($source) || ! Str::isUuid($source)) {
                throw new LogicException('Les identifiants durables doivent être initialisés avant la synchronisation.');
            }
            $actorId ??= $model->getAttribute('user_id') ?? $model->getAttribute('server_id');
            $actorUuid = $actorId === null ? null : User::withTrashed()->whereKey($actorId)->value('uuid');
            $eventUuid = (string) Str::uuid();
            $event     = EvenementSynchronisation::query()->create([
                'uuid'    => $eventUuid, 'type' => $type, 'objet_type' => $model->getTable(), 'objet_uuid' => $uuid,
                'payload' => [], 'statut' => 'en_attente', 'tentatives' => 0,
            ]);
            $event->forceFill([
                'sequence' => $event->getKey(),
                'payload'  => array_replace($payload, [
                    'id'       => $model->getKey(), 'uuid' => $uuid, 'table' => $model->getTable(),
                    'envelope' => [
                        'schema_version' => 1, 'event_uuid' => $eventUuid, 'source_uuid' => $source,
                        'sequence'       => $event->getKey(), 'occurred_at' => $event->created_at->toISOString(),
                        'type'           => $type, 'object' => ['type' => $model->getTable(), 'uuid' => $uuid],
                        'context'        => $payload, 'actor_uuid' => $actorUuid, 'data' => SyncSnapshot::capture($model),
                    ],
                ]),
            ])->save();

            return $event;
        });
    }
}
