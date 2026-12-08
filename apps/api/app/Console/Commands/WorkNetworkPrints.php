<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\NetworkPrintService;
use Illuminate\Console\Command;
use Throwable;

class WorkNetworkPrints extends Command
{
    protected $signature = 'printing:work {destination : caisse ou cuisine} {--once : Traiter une demande puis quitter} {--max-jobs=0 : Quitter après ce nombre de demandes} {--max-time=3600 : Durée maximale du processus en secondes}';

    protected $description = 'Traite en continu une destination d’impression, avec une attente au repos de 250 ms.';

    public function handle(NetworkPrintService $prints): int
    {
        $destination = (string) $this->argument('destination');
        if (! in_array($destination, ['caisse', 'cuisine'], true)) {
            $this->error('Choisissez caisse ou cuisine.');

            return self::FAILURE;
        }
        $running = true;
        if (function_exists('pcntl_signal')) {
            $this->trap([SIGTERM, SIGINT], function () use (&$running): void {
                $running = false;
            });
        }
        $started   = hrtime(true);
        $maxTime   = max(1, (int) $this->option('max-time'));
        $maxJobs   = max(0, (int) $this->option('max-jobs'));
        $processed = 0;
        $this->info('Impression continue : ' . $destination);
        while ($running && (hrtime(true) - $started) / 1_000_000_000 < $maxTime) {
            try {
                $count = $prints->dispatchPending(1, $destination);
                $processed += $count;
            } catch (Throwable $error) {
                report($error);
                if ($this->option('once')) {
                    return self::FAILURE;
                }
                usleep(1_000_000);

                continue;
            }
            if ($this->option('once') || ($maxJobs > 0 && $processed >= $maxJobs)) {
                break;
            }
            if ($count === 0) {
                usleep(250_000);
            }
        }

        return self::SUCCESS;
    }
}
