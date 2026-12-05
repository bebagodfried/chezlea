<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class BackupService
{
    public function __construct(private BackupArchive $archive, private BackupDatabase $database) {}

    public function create(): string
    {
        return $this->locked(function (): string {
            $work = $this->work();
            try {
                $manifest = $this->database->snapshot($work, function (string $databaseFile, array $metadata, array $photos) use ($work): array {
                    $files = [basename($databaseFile) => $this->fingerprint($databaseFile)];
                    foreach ($photos as $photo) {
                        if ($photo === '') {
                            continue;
                        }
                        if (! is_string($photo) || ! preg_match('~\Aarticles/[a-zA-Z0-9]+\.(?:jpg|jpeg|png|webp)\z~', $photo)) {
                            throw new RuntimeException('Chemin de photo non pris en charge.');
                        }
                        $source = Storage::disk('local')->path($photo);
                        $root   = realpath(Storage::disk('local')->path(''));
                        $real   = realpath($source);
                        if ($root === false || $real === false || ! str_starts_with($real, $root . DIRECTORY_SEPARATOR) || is_link($source)) {
                            throw new RuntimeException('Photo manquante ou lien symbolique non autorisé.');
                        }
                        File::ensureDirectoryExists($work . '/articles', 0700);
                        if (! copy($source, $work . '/' . $photo)) {
                            throw new RuntimeException('La photo n’a pas pu être sauvegardée.');
                        }
                        chmod($work . '/' . $photo, 0600);
                        $files[$photo] = $this->fingerprint($work . '/' . $photo);
                    }

                    return ['version' => 1, 'uuid' => (string) Str::uuid(), 'created_at' => now()->toIso8601String(), 'database' => $metadata, 'application_key_sha256' => hash('sha256', (string) config('app.key')), 'files' => $files];
                });
                $zip = new ZipArchive;
                if ($zip->open($work . '/bundle.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                    throw new RuntimeException('Création de l’archive impossible.');
                }
                foreach ($manifest['files'] as $name => $entry) {
                    $zip->addFile($work . '/' . $name, $name);
                }
                $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                if (! $zip->close()) {
                    throw new RuntimeException('Fermeture de l’archive impossible.');
                }
                chmod($work . '/bundle.zip', 0600);
                $this->archive->encrypt($work . '/bundle.zip', $work . '/encrypted.clb');
                $this->verifyAt($work . '/encrypted.clb');
                $destination = $this->directory() . '/chezlea-' . now()->format('Ymd-His') . '-' . $manifest['uuid'] . '.clb';
                if (! rename($work . '/encrypted.clb', $destination)) {
                    throw new RuntimeException('Publication de la sauvegarde impossible.');
                }
                $this->status(['ok' => true, 'finished_at' => now()->toIso8601String(), 'archive' => basename($destination)]);
                $this->prune($destination);

                return $destination;
            } catch (Throwable $exception) {
                $this->status(['ok' => false, 'finished_at' => now()->toIso8601String(), 'message' => 'Sauvegarde échouée. Les sauvegardes précédentes ont été conservées.']);
                throw $exception;
            } finally {
                File::deleteDirectory($work);
            }
        });
    }

    /** @return array<string, mixed> */
    public function verify(string $path): array
    {
        return $this->locked(fn (): array => $this->verifyAt($path));
    }

    /** @return array<string, mixed> */
    public function restore(string $path, string $destination, ?string $database): array
    {
        return $this->locked(function () use ($path, $destination, $database): array {
            if (file_exists($destination) || is_link($destination)) {
                throw new RuntimeException('La destination existe déjà : aucun écrasement autorisé.');
            }
            $work = $this->work();
            try {
                $this->archive->decrypt($path, $work . '/bundle.zip');
                $manifest = $this->archive->extract($work . '/bundle.zip', $work . '/recovered');
                File::ensureDirectoryExists(dirname($destination), 0700);
                if (! mkdir($destination, 0700)) {
                    throw new RuntimeException('La destination existe déjà ou est indisponible.');
                }
                foreach ($manifest['files'] as $name => $entry) {
                    $target = $destination . '/' . str_replace('/', DIRECTORY_SEPARATOR, $name);
                    File::ensureDirectoryExists(dirname($target), 0700);
                    $input  = fopen($work . '/recovered/' . $name, 'rb');
                    $output = fopen($target, 'xb');
                    if ($input === false || $output === false) {
                        throw new RuntimeException('Écriture de la restauration impossible.');
                    }
                    chmod($target, 0600);
                    try {
                        $copied = stream_copy_to_stream($input, $output);
                    } finally {
                        fclose($input);
                        fclose($output);
                    }
                    if ($copied !== $entry['size'] || ! hash_equals($entry['sha256'], hash_file('sha256', $target))) {
                        throw new RuntimeException('La copie restaurée est incohérente.');
                    }
                }
                $this->database->restore($destination, $manifest, $database);
                file_put_contents($destination . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
                chmod($destination . '/manifest.json', 0600);

                return $manifest;
            } finally {
                File::deleteDirectory($work);
            }
        });
    }

    /** @return array<string, mixed> */
    private function verifyAt(string $path): array
    {
        $work = $this->work();
        try {
            $this->archive->decrypt($path, $work . '/bundle.zip');

            return $this->archive->extract($work . '/bundle.zip', $work . '/checked');
        } finally {
            File::deleteDirectory($work);
        }
    }

    /** @return array{size: int, sha256: string} */
    private function fingerprint(string $path): array
    {
        return ['size' => filesize($path), 'sha256' => hash_file('sha256', $path)];
    }

    private function prune(string $latest): void
    {
        $days = max(1, (int) config('backups.retention_days'));
        foreach (glob($this->directory() . '/chezlea-*.clb') ?: [] as $path) {
            if ($path !== $latest && ! is_link($path) && preg_match('/\Achezlea-\d{8}-\d{6}-[a-f0-9-]{36}\.clb\z/', basename($path)) && filemtime($path) < now()->subDays($days)->getTimestamp()) {
                unlink($path);
            }
        }
    }

    /** @param array<string, mixed> $status */
    private function status(array $status): void
    {
        $temp = $this->directory() . '/status-' . Str::uuid() . '.tmp';
        file_put_contents($temp, json_encode($status, JSON_THROW_ON_ERROR));
        chmod($temp, 0600);
        rename($temp, $this->directory() . '/status.json');
    }

    private function directory(): string
    {
        $directory = rtrim((string) config('backups.directory'), '/\\');
        if ($directory === '') {
            throw new RuntimeException('Dossier de sauvegarde non configuré.');
        }
        File::ensureDirectoryExists($directory, 0700);

        return $directory;
    }

    private function work(): string
    {
        $work = $this->directory() . '/.work-' . Str::uuid();
        if (! mkdir($work, 0700)) {
            throw new RuntimeException('Dossier temporaire indisponible.');
        }

        return $work;
    }

    private function locked(callable $operation): mixed
    {
        $handle = fopen($this->directory() . '/.lock', 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Une sauvegarde ou restauration est déjà en cours.');
        }
        try {
            return $operation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
