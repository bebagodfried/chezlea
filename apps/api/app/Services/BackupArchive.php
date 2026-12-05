<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use ZipArchive;

class BackupArchive
{
    private const MAGIC = "CHEZLEA-BACKUP-1\n";

    private const CHUNK = 65536;

    public function encrypt(string $source, string $target): void
    {
        $salt             = random_bytes(16);
        $key              = $this->key($salt);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $input            = fopen($source, 'rb');
        $output           = fopen($target, 'xb');
        if ($input === false || $output === false) {
            throw new RuntimeException('Impossible de créer la sauvegarde chiffrée.');
        }
        chmod($target, 0600);
        try {
            $this->write($output, self::MAGIC . $salt . $header);
            while (! feof($input)) {
                $plain = fread($input, self::CHUNK);
                if ($plain === false) {
                    throw new RuntimeException('Lecture de la sauvegarde interrompue.');
                }
                if ($plain !== '') {
                    $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $plain, self::MAGIC);
                    $this->write($output, pack('N', strlen($cipher)) . $cipher);
                }
            }
            $final = sodium_crypto_secretstream_xchacha20poly1305_push($state, '', self::MAGIC, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            $this->write($output, pack('N', strlen($final)) . $final);
        } finally {
            sodium_memzero($key);
            sodium_memzero($state);
            fclose($input);
            fclose($output);
        }
    }

    public function decrypt(string $source, string $target): void
    {
        $input = fopen($source, 'rb');
        if ($input === false) {
            throw new RuntimeException('Sauvegarde introuvable.');
        }
        $output = null;
        try {
            if ($this->read($input, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Format de sauvegarde inconnu.');
            }
            $salt   = $this->read($input, 16);
            $key    = $this->key($salt);
            $state  = sodium_crypto_secretstream_xchacha20poly1305_init_pull($this->read($input, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
            $output = fopen($target, 'xb');
            if ($output === false) {
                throw new RuntimeException('La destination temporaire existe déjà.');
            }
            chmod($target, 0600);
            while (true) {
                $size = unpack('Nsize', $this->read($input, 4))['size'];
                if ($size < 17 || $size > self::CHUNK + 17) {
                    throw new RuntimeException('Sauvegarde tronquée ou altérée.');
                }
                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $this->read($input, $size), self::MAGIC);
                if ($result === false) {
                    throw new RuntimeException('Clé incorrecte ou sauvegarde altérée.');
                }
                [$plain, $tag] = $result;
                $this->write($output, $plain);
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    if (fread($input, 1) !== '') {
                        throw new RuntimeException('Données supplémentaires après la sauvegarde.');
                    }
                    break;
                }
            }
        } finally {
            if (isset($key)) {
                sodium_memzero($key);
            }
            if (isset($state)) {
                sodium_memzero($state);
            }
            fclose($input);
            if (is_resource($output)) {
                fclose($output);
            }
        }
    }

    /** @return array<string, mixed> */
    public function extract(string $zipPath, string $directory): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Archive interne invalide.');
        }
        try {
            $raw      = $zip->getFromName('manifest.json', 1024 * 1024);
            $manifest = is_string($raw) ? json_decode($raw, true, flags: JSON_THROW_ON_ERROR) : null;
            if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1 || ! is_string($manifest['created_at'] ?? null) || ! is_array($manifest['database'] ?? null) || ! in_array($manifest['database']['driver'] ?? null, ['sqlite', 'pgsql'], true) || ! is_array($manifest['database']['counts'] ?? null) || ! is_array($manifest['files'] ?? null) || $zip->numFiles !== count($manifest['files']) + 1) {
                throw new RuntimeException('Manifeste de sauvegarde invalide.');
            }
            foreach ($manifest['database']['counts'] as $table => $count) {
                if (! is_string($table) || ! is_int($count) || $count < 0) {
                    throw new RuntimeException('Totaux de sauvegarde invalides.');
                }
            }
            $size = 0;
            foreach ($manifest['files'] as $name => $entry) {
                if (! is_string($name) || ! preg_match('~\A(?:database\.(?:sqlite|dump)|articles/[a-zA-Z0-9]+\.(?:jpg|jpeg|png|webp))\z~', $name) || ! is_array($entry) || ! is_int($entry['size'] ?? null) || $entry['size'] < 0 || ! preg_match('/\A[a-f0-9]{64}\z/', $entry['sha256'] ?? '')) {
                    throw new RuntimeException('Chemin ou empreinte de sauvegarde invalide.');
                }
                $size += $entry['size'];
                if ($size > (int) config('backups.max_unpacked_bytes') || ($zip->statName($name)['size'] ?? -1) !== $entry['size']) {
                    throw new RuntimeException('Taille de sauvegarde incohérente ou excessive.');
                }
            }
            $database = $manifest['database']['driver'] === 'sqlite' ? 'database.sqlite' : 'database.dump';
            if (! isset($manifest['files'][$database])) {
                throw new RuntimeException('Base absente de la sauvegarde.');
            }
            foreach ($manifest['files'] as $name => $entry) {
                $path = $directory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
                if (! is_dir(dirname($path))) {
                    mkdir(dirname($path), 0700, true);
                }
                $stream = $zip->getStream($name);
                $output = fopen($path, 'xb');
                if ($stream === false || $output === false) {
                    throw new RuntimeException('Extraction de la sauvegarde impossible.');
                }
                chmod($path, 0600);
                try {
                    $copied = stream_copy_to_stream($stream, $output, $entry['size'] + 1);
                } finally {
                    fclose($stream);
                    fclose($output);
                }
                if ($copied !== $entry['size'] || ! hash_equals($entry['sha256'], hash_file('sha256', $path))) {
                    throw new RuntimeException('Empreinte de sauvegarde incorrecte.');
                }
            }

            return $manifest;
        } finally {
            $zip->close();
        }
    }

    private function key(string $salt): string
    {
        $configured = (string) config('backups.key');
        $key        = str_starts_with($configured, 'base64:') ? base64_decode(substr($configured, 7), true) : $configured;
        if (! is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('Une clé de sauvegarde de 32 octets est requise (BACKUP_ENCRYPTION_KEY ou APP_KEY).');
        }

        return hash_hkdf('sha256', $key, 32, 'chezlea-local-backup-v1', $salt);
    }

    /** @param resource $stream */
    private function read($stream, int $length): string
    {
        $value = '';
        while (strlen($value) < $length) {
            $chunk = fread($stream, $length - strlen($value));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Sauvegarde tronquée.');
            }
            $value .= $chunk;
        }

        return $value;
    }

    /** @param resource $stream */
    private function write($stream, string $value): void
    {
        while ($value !== '') {
            $written = fwrite($stream, $value);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Écriture de sauvegarde interrompue.');
            }
            $value = substr($value, $written);
        }
    }
}
