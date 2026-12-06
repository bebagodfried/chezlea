<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SyncInitialization;
use Illuminate\Console\Command;
use Throwable;

class InitializeSync extends Command
{
    protected $signature = 'sync:initialize {--enqueue : Préparer une fois les instantanés, en maintenance, sans envoyer de données}';

    protected $description = 'Prévisualiser ou préparer la synchronisation initiale des données historiques';

    public function handle(SyncInitialization $initialization): int
    {
        try {
            if (! $this->option('enqueue')) {
                $preview = $initialization->preview();
                $this->table(['Données', 'Nombre'], collect($preview['counts'])->map(fn ($count, $table): array => [$table, $count])->values()->all());
                $this->info('Instantanés à préparer : ' . $preview['total']);
                $this->comment($preview['state'] ? 'Initialisation déjà préparée : ' . $preview['state']['uuid'] : 'Prévisualisation uniquement. Aucune écriture et aucun envoi.');

                return self::SUCCESS;
            }
            $state = $initialization->initialize();
            $this->info('Initialisation préparée : ' . $state['uuid'] . ' (' . $state['total'] . ' instantanés).');
            $this->comment('Aucun envoi effectué. Les anciens événements sont conservés, sans être déclarés confirmés.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
