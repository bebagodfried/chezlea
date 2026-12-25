<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\StockAlertService;
use Illuminate\Console\Command;

class NotifyStockThresholds extends Command
{
    protected $signature = 'stock:notify';

    protected $description = 'Notifier les administrateurs actifs des seuils de stock atteints';

    public function handle(StockAlertService $alerts): int
    {
        $result = $alerts->scan();
        $this->info($result['queued'] . ' notification(s) mise(s) en file, ' . $result['failed'] . ' échec(s).');

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
