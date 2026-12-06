<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EvenementSynchronisation;
use App\Models\Setting;
use App\Services\SyncInitialization;
use Illuminate\Console\Command;

class SyncStatus extends Command
{
    protected $signature = 'sync:status';

    protected $description = 'Afficher le mode, l’identifiant local et le retard de synchronisation sans révéler de secret';

    public function handle(): int
    {
        $pending        = SyncInitialization::pending();
        $initialization = SyncInitialization::state();
        $this->table(['Indicateur', 'Valeur'], [
            ['Mode', config('sync.mode')],
            ['Source locale', Setting::query()->where('key', 'sync_source_uuid')->value('value') ?? 'absente'],
            ['Initialisation', $initialization['uuid'] ?? 'non préparée'],
            ['Anciens événements conservés', $initialization ? EvenementSynchronisation::query()->whereNull('confirme_le')->where('id', '<=', $initialization['cutoff'])->count() : 0],
            ['En attente', (clone $pending)->count()],
            ['Anciens événements à initialiser', (clone $pending)->whereNull('sequence')->count()],
            ['Plus ancien en attente', (clone $pending)->min('created_at') ?? '-'],
            ['Dernière confirmation locale', EvenementSynchronisation::query()->max('confirme_le') ?? '-'],
            ['Dernière erreur du premier événement', (clone $pending)->orderByRaw('CASE WHEN sequence IS NULL THEN 0 ELSE 1 END')->orderBy('sequence')->orderBy('id')->value('erreur') ?? '-'],
        ]);

        return self::SUCCESS;
    }
}
