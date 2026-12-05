<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class VerifyBackup extends Command
{
    protected $signature = 'backup:verify {archive : Chemin de l’archive chiffrée .clb}';

    protected $description = 'Vérifier le chiffrement, le manifeste et les empreintes sans modifier la base active';

    public function handle(BackupService $backups): int
    {
        try {
            $manifest = $backups->verify((string) $this->argument('archive'));
            $this->info('Intégrité vérifiée : ' . $manifest['created_at'] . ' / ' . $manifest['database']['driver'] . ' / ' . count($manifest['files']) . ' fichier(s).');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
