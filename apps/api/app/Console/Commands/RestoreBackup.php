<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class RestoreBackup extends Command
{
    protected $signature = 'backup:restore {archive : Archive chiffrée .clb} {destination : Nouveau dossier de récupération} {--database= : Nouvelle base PostgreSQL chezlea_restore_...}';

    protected $description = 'Restaurer et contrôler une sauvegarde dans une nouvelle destination, sans basculer la base active';

    public function handle(BackupService $backups): int
    {
        try {
            $manifest = $backups->restore((string) $this->argument('archive'), (string) $this->argument('destination'), $this->option('database'));
            $this->info('Restauration vérifiée dans ' . $this->argument('destination') . '. La configuration de la base active est inchangée.');
            $this->comment('Vérifiez les données récupérées avant toute bascule. Conservez la APP_KEY d’origine pour les valeurs chiffrées.');
            $this->line('Date de la sauvegarde : ' . $manifest['created_at']);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            $this->comment('La base active est inchangée. Une destination partielle peut subsister pour diagnostic.');

            return self::FAILURE;
        }
    }
}
