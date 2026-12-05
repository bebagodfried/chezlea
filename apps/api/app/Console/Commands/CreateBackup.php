<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class CreateBackup extends Command
{
    protected $signature = 'backup:create';

    protected $description = 'Créer une sauvegarde locale chiffrée et vérifiée de la base et des photos';

    public function handle(BackupService $backups): int
    {
        try {
            $path = $backups->create();
            $this->info('Sauvegarde chiffrée, vérifiée et enregistrée : ' . $path);
            $this->comment('Conservez la clé BACKUP_ENCRYPTION_KEY (ou APP_KEY utilisée par défaut) séparément.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
