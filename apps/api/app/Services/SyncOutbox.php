<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementSynchronisation;
use Illuminate\Database\Eloquent\Model;

class SyncOutbox
{
    /** @param array<string, mixed> $payload */
    public static function record(string $type, Model $model, array $payload = []): void
    {
        $uuid = $model->getAttribute('uuid');
        $key  = $model->getKey();

        EvenementSynchronisation::query()->create([
            'type'       => $type,
            'objet_type' => $model->getTable(),
            'objet_uuid' => is_string($uuid) && $uuid !== '' ? $uuid : (string) $key,
            'payload'    => $payload + [
                'id'    => $key,
                'uuid'  => $uuid,
                'table' => $model->getTable(),
            ],
            'statut'     => 'en_attente',
            'tentatives' => 0,
        ]);
    }
}
