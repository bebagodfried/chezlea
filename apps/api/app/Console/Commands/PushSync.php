<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SyncSender;
use Illuminate\Console\Command;
use RuntimeException;

class PushSync extends Command
{
    protected $signature = 'sync:push';

    protected $description = 'Transmettre un lot signé au serveur distant et confirmer uniquement après son accusé de réception';

    public function handle(SyncSender $sender): int
    {
        try {
            $result = $sender->push();
            $this->line($result['state'] . ' : ' . $result['confirmed'] . ' événement(s) confirmé(s).');

            return in_array($result['state'], ['disabled', 'busy', 'idle', 'deferred', 'confirmed'], true) ? self::SUCCESS : self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
