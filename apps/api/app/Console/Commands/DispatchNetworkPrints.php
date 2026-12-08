<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\NetworkPrintService;
use Illuminate\Console\Command;

class DispatchNetworkPrints extends Command
{
    protected $signature = 'printing:dispatch {--limit=10 : Nombre maximal de demandes par passage}';

    protected $description = 'Envoie les impressions en attente ; ne reprend jamais un envoi incertain automatiquement.';

    public function handle(NetworkPrintService $prints): int
    {
        $count = $prints->dispatchPending(max(1, min(50, (int) $this->option('limit'))));
        $this->info($count . ' demande(s) traitée(s).');

        return self::SUCCESS;
    }
}
