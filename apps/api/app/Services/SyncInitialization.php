<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementSynchronisation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

class SyncInitialization
{
    private const KEY = 'sync_initialization';

    /** @var list<class-string<Model>> */
    private const MODELS = [
        User::class, \App\Models\Familly::class, \App\Models\Table::class, \App\Models\Article::class,
        \App\Models\Order::class, \App\Models\OrderItem::class, \App\Models\BonPreparation::class,
        \App\Models\SessionCaisse::class, \App\Models\Encaissement::class, \App\Models\Paiement::class,
        \App\Models\MouvementStock::class, \App\Models\Annulation::class, \App\Models\Remboursement::class,
        \App\Models\Decaissement::class, \App\Models\Impression::class, \App\Models\EvenementAudit::class,
    ];

    /** @return array<string, mixed>|null */
    public static function state(): ?array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');
        if ($value === null) {
            return null;
        }
        try {
            $state = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('Le registre d’initialisation de la synchronisation est invalide.');
        }
        if (! is_array($state) || ! Str::isUuid($state['uuid'] ?? '') || ! is_int($state['cutoff'] ?? null) || $state['cutoff'] < 0 || ($state['source_uuid'] ?? null) !== Setting::query()->where('key', 'sync_source_uuid')->value('value')) {
            throw new RuntimeException('Le registre d’initialisation ne correspond pas à cette installation.');
        }

        return $state;
    }

    public static function pending(): Builder
    {
        return EvenementSynchronisation::query()->whereNull('confirme_le')->where('id', '>', self::state()['cutoff'] ?? 0);
    }

    /** @return array<string, mixed> */
    public function preview(): array
    {
        $counts = [];
        foreach (self::MODELS as $class) {
            $model                      = new $class;
            $counts[$model->getTable()] = $this->query($model)->count();
        }

        return ['counts' => $counts, 'total' => array_sum($counts), 'pending' => self::pending()->count(), 'state' => self::state()];
    }

    /** @return array<string, mixed> */
    public function initialize(): array
    {
        if (! in_array(config('sync.mode'), ['local', 'disabled'], true)) {
            throw new RuntimeException('L’initialisation doit être exécutée sur l’installation locale, pas sur la réplique.');
        }
        if (($existing = self::state()) !== null) {
            return $existing;
        }
        if (! app()->isDownForMaintenance()) {
            throw new RuntimeException('Activez d’abord la maintenance avec php artisan down, puis réessayez.');
        }
        $result = Cache::store(config('sync.lock_store'))->lock('sync:push', 3600)->get(function (): array {
            return DB::transaction(function (): array {
                $driver = DB::connection()->getDriverName();
                if ($driver === 'pgsql') {
                    $tables = [...SyncProtocol::TABLES, 'evenements_synchronisation', 'settings'];
                    DB::statement('LOCK TABLE ' . implode(', ', $tables) . ' IN SHARE ROW EXCLUSIVE MODE');
                } elseif ($driver !== 'sqlite') {
                    throw new RuntimeException('Initialisation disponible uniquement avec PostgreSQL.');
                }
                if (($existing = self::state()) !== null) {
                    return $existing;
                }
                $source = Setting::query()->where('key', 'sync_source_uuid')->value('value');
                if (! is_string($source) || ! Str::isUuid($source)) {
                    throw new RuntimeException('Identifiant durable de cette installation absent.');
                }
                $state = ['uuid' => (string) Str::uuid(), 'source_uuid' => $source, 'cutoff' => (int) EvenementSynchronisation::query()->max('id'), 'created_at' => now()->toISOString(), 'counts' => [], 'total' => 0];
                foreach (self::MODELS as $class) {
                    $model                               = new $class;
                    $state['counts'][$model->getTable()] = $this->query($model)->count();
                }
                $state['total'] = array_sum($state['counts']);
                $index          = 0;
                foreach (self::MODELS as $class) {
                    $model = new $class;
                    $count = 0;
                    $this->query($model)->chunkById(100, function ($records) use (&$count, &$index, $state): void {
                        foreach ($records as $record) {
                            $event = SyncOutbox::record('snapshot.initialized', $record, ['initialization_uuid' => $state['uuid'], 'initialization_total' => $state['total'], 'initialization_index' => ++$index]);
                            $batch = ['schema_version' => 1, 'source_uuid' => $state['source_uuid'], 'events' => [$event->payload['envelope']]];
                            if (strlen(SyncProtocol::encode($batch)) > (int) config('sync.max_bytes')) {
                                throw new RuntimeException('Un objet dépasse la taille d’un lot de synchronisation : ' . $record->getTable() . '/' . $record->uuid);
                            }
                            $count++;
                        }
                    });
                    if ($count !== $state['counts'][$model->getTable()]) {
                        throw new RuntimeException('Les données ont changé pendant l’initialisation. Réessayez en maintenance.');
                    }
                }
                DB::table('settings')->insert(['key' => self::KEY, 'value' => SyncProtocol::encode($state), 'type' => 'string', 'group' => 'sync', 'label' => 'Initialisation de la synchronisation', 'is_readonly' => true, 'created_at' => now(), 'updated_at' => now()]);

                return $state;
            }, 3);
        });
        if (! is_array($result)) {
            throw new RuntimeException('Un envoi ou une initialisation est déjà en cours. Réessayez plus tard.');
        }

        return $result;
    }

    private function query(Model $model): Builder
    {
        return $model instanceof User ? $model->newQuery()->withTrashed() : $model->newQuery();
    }
}
