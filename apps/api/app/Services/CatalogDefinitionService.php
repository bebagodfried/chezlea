<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CatalogDefinitionService
{
    /** @param array<string, mixed> $data */
    public function save(Familly|Table $record, array $data, User $actor): Familly|Table
    {
        Gate::forUser($actor)->authorize($record instanceof Table && ! $record->exists ? 'tables.create' : 'catalog.manage');

        return DB::transaction(function () use ($record, $data, $actor): Familly|Table {
            $created = ! $record->exists;
            if (! $created) {
                $record = $record->newQuery()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            }
            $before = $created ? null : SyncSnapshot::capture($record);
            $record->fill($data);
            if (! $created && ! $record->isDirty()) {
                return $record;
            }
            $record->save();
            $family = $record instanceof Familly;
            $type   = $family ? 'family' : 'table';
            EvenementAudit::query()->create([
                'user_id'    => $actor->id, 'action' => ($family ? 'famille' : 'table') . ($created ? '.creee' : '.modifiee'),
                'objet_type' => $type, 'objet_uuid' => $record->uuid,
                'avant'      => $before, 'apres' => SyncSnapshot::capture($record), 'survenu_le' => now(),
            ]);
            SyncOutbox::record($type . ($created ? '.created' : '.updated'), $record, [], (int) $actor->id);

            return $record;
        });
    }
}
