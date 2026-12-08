<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class EscPosRenderer
{
    /** Raster text preserves accents and prevents document text from injecting ESC/POS commands. */
    public function render(string $text, int $width, bool $cut): string
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        if (! in_array($width, [416, 576], true) || ! is_file($font) || ! function_exists('imagettftext')) {
            throw new RuntimeException('Rendu ESC/POS indisponible. Vérifiez la police et GD sur le serveur.');
        }
        $text  = preg_replace('/[^\P{C}\n]/u', '', $text) ?? $text;
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $line = '';
            foreach (mb_str_split($paragraph) as $character) {
                $box = imagettfbbox(14, 0, $font, $line . $character);
                if ($width - 24 < $box[2] - $box[0] && $line !== '') {
                    $lines[] = $line;
                    $line    = '';
                }
                $line .= $character;
            }
            $lines[] = $line;
        }
        if (count($lines) > 900) {
            throw new RuntimeException('Ticket trop long : utilisez l’impression du navigateur.');
        }
        $bytes  = "\x1b\x40";
        $stride = intdiv($width, 8);
        foreach ($lines as $line) {
            $image = imagecreatetruecolor($width, 26);
            imagefill($image, 0, 0, 0xFFFFFF);
            imagettftext($image, 14, 0, 12, 20, 0, $font, $line);
            $raster = '';
            for ($y = 0; $y < 26; $y++) {
                for ($x = 0; $x < $width; $x += 8) {
                    $byte = 0;
                    for ($bit = 0; $bit < 8; $bit++) {
                        $rgb = imagecolorat($image, $x + $bit, $y);
                        if ((($rgb >> 16) & 255) + (($rgb >> 8) & 255) + ($rgb & 255) < 384) {
                            $byte |= 128 >> $bit;
                        }
                    }
                    $raster .= chr($byte);
                }
            }
            $bytes .= "\x1d\x76\x30\x00" . pack('vv', $stride, 26) . $raster;
        }

        return $bytes . "\x1b\x64\x04" . ($cut ? "\x1d\x56\x42\x00" : '');
    }
}
