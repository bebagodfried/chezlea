<?php

declare(strict_types=1);

namespace App\Services;

use GdImage;
use RuntimeException;

class EscPosRenderer
{
    private const MAX_HEIGHT = 24000;

    private array $widths = [];

    /** Raster bands preserve accents and do not execute document text as printer commands. */
    public function render(string|array $document, int $width, bool $cut): string
    {
        $plan   = $this->layout($document, $width);
        $bytes  = "\x1b\x40";
        $stride = intdiv($width, 8);
        for ($top = 0; $top < $plan['height']; $top += 256) {
            $height = min(256, $plan['height'] - $top);
            $image  = $this->draw($plan, $width, $top, $height);
            $raster = '';
            for ($y = 0; $y < $height; $y++) {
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
            $bytes .= "\x1d\x76\x30\x00" . pack('vv', $stride, $height) . $raster;
            unset($image);
        }

        return $bytes . "\x1b\x64\x04" . ($cut ? "\x1d\x56\x42\x00" : '');
    }

    /** Preview and printer output use the same placement plan. */
    public function preview(string|array $document, int $width): GdImage
    {
        $plan = $this->layout($document, $width);

        return $this->draw($plan, $width, 0, $plan['height']);
    }

    /** @return array{height:int, commands:list<array<string, mixed>>} */
    public function layout(string|array $document, int $width): array
    {
        if (! in_array($width, [416, 576], true) || ! function_exists('imagettftext') || ! is_file($this->font(false)) || ! is_file($this->font(true))) {
            throw new RuntimeException('Rendu ESC/POS indisponible. Vérifiez la police et GD sur le serveur.');
        }
        $document = is_string($document) ? ThermalTicketLayout::legacy($document) : $document;
        if (($document['version'] ?? null) !== 1 || ! is_array($document['blocks'] ?? null) || count($document['blocks']) > 2000) {
            throw new RuntimeException('Format du ticket invalide.');
        }
        $this->widths = [];
        $commands     = [];
        $y            = 14;
        $margin       = 16;
        $available    = $width - 2 * $margin;
        foreach ($document['blocks'] as $block) {
            $size = match ($block['size'] ?? 'normal') {
                'brand' => 23, 'heading' => 16, 'large' => 19, 'small' => 11, default => 13,
            };
            $bold       = (bool) ($block['bold'] ?? false);
            $lineHeight = (int) ceil($size * 1.65);
            switch ($block['type'] ?? '') {
                case 'brand_header':
                    $logo = (string) ($block['logo'] ?? '');
                    $this->logoBytes($logo);
                    $logoSize   = $width === 576 ? 112 : 88;
                    $commands[] = ['type' => 'logo', 'data' => $logo, 'x' => $margin, 'y' => $y, 'size' => $logoSize];
                    $infoY      = $y;
                    $infoLeft   = $margin + $logoSize + 12;
                    $infoWidth  = $width - $margin - $infoLeft;
                    foreach ($block['lines'] ?? [] as $info) {
                        foreach ($this->wrap((string) $info, $infoWidth, 11, false) as $line) {
                            $this->place($commands, $line, $infoLeft, $infoY, $infoWidth, 11, false, 'right');
                            $infoY += 19;
                        }
                    }
                    $y = max($y + $logoSize, $infoY) + 12;
                    break;
                case 'table_row':
                    $cells = $block['cells'] ?? [];
                    if (! is_array($cells) || count($cells) !== 4) {
                        throw new RuntimeException('Ligne du ticket invalide.');
                    }
                    $columnWidths   = [(int) floor($available * .12), (int) floor($available * .42), (int) floor($available * .23)];
                    $columnWidths[] = $available - array_sum($columnWidths);
                    $wrapped        = [];
                    foreach (array_values($cells) as $index => $cell) {
                        $wrapped[] = $this->wrap((string) $cell, $columnWidths[$index] - 8, 11, $bold);
                    }
                    $rowHeight = max(array_map(count(...), $wrapped)) * 19 + 10;
                    $left      = $margin;
                    foreach ($wrapped as $index => $lines) {
                        foreach ($lines as $lineIndex => $line) {
                            $this->place($commands, $line, $left + 4, $y + 4 + $lineIndex * 19, $columnWidths[$index] - 8, 11, $bold, $index < 2 ? 'left' : 'right');
                        }
                        $left += $columnWidths[$index];
                    }
                    $y += $rowHeight;
                    $commands[] = ['type' => 'rule', 'x' => $margin, 'right' => $width - $margin - 1, 'y' => $y];
                    break;
                case 'rule':
                    $y += 7;
                    $commands[] = ['type' => 'rule', 'x' => $margin, 'right' => $width - $margin - 1, 'y' => $y];
                    $y += 10;
                    break;
                case 'text':
                    $lines = $this->wrap((string) ($block['text'] ?? ''), $available, $size, $bold);
                    foreach ($lines as $line) {
                        $this->place($commands, $line, $margin, $y, $available, $size, $bold, $block['align'] ?? 'left');
                        $y += $lineHeight;
                    }
                    $y += 4;
                    break;
                case 'columns':
                    $rightWidth = (int) floor($available * .40);
                    $leftWidth  = $available - $rightWidth - 12;
                    $left       = $this->wrap((string) ($block['left'] ?? ''), $leftWidth, $size, $bold);
                    $right      = $this->wrap((string) ($block['right'] ?? ''), $rightWidth, $size, $bold);
                    for ($i = 0; $i < max(count($left), count($right)); $i++) {
                        $this->place($commands, $left[$i] ?? '', $margin, $y, $leftWidth, $size, $bold);
                        $this->place($commands, $right[$i] ?? '', $width - $margin - $rightWidth, $y, $rightWidth, $size, $bold, 'right');
                        $y += $lineHeight;
                    }
                    $y += 5;
                    break;
                case 'item':
                    $quantity      = (string) ($block['quantity'] ?? '');
                    $quantityWidth = min(88, max(46, $this->textWidth($quantity, 21, true) + 8));
                    $hasTotal      = isset($block['total']);
                    $amountWidth   = $hasTotal ? (int) floor($available * .32) : 0;
                    $nameWidth     = $available - $quantityWidth - ($hasTotal ? $amountWidth + 12 : 0);
                    $names         = $this->wrap((string) ($block['name'] ?? ''), $nameWidth, 21, true);
                    $amounts       = $hasTotal ? $this->wrap((string) $block['total'], $amountWidth, 16, true) : [];
                    $quantities    = $this->wrap($quantity, $quantityWidth - 4, 21, true);
                    for ($i = 0; $i < max(count($names), count($amounts), count($quantities)); $i++) {
                        $this->place($commands, $quantities[$i] ?? '', $margin, $y, $quantityWidth - 4, 21, true);
                        $this->place($commands, $names[$i] ?? '', $margin + $quantityWidth, $y, $nameWidth, 21, true);
                        if ($hasTotal) {
                            $this->place($commands, $amounts[$i] ?? '', $width - $margin - $amountWidth, $y + 1, $amountWidth, 16, true, 'right');
                        }
                        $y += 35;
                    }
                    $y += 6;
                    break;
                default:
                    throw new RuntimeException('Bloc du ticket invalide.');
            }
            if ($y > self::MAX_HEIGHT - 16) {
                throw new RuntimeException('Ticket trop long : utilisez l’impression du navigateur.');
            }
        }

        return ['height' => max(32, $y + 16), 'commands' => $commands];
    }

    private function font(bool $bold): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans' . ($bold ? '-Bold' : '') . '.ttf');
    }

    private function textWidth(string $text, int $size, bool $bold): int
    {
        $key = ($bold ? 'b' : 'r') . $size . ':' . $text;
        if (! isset($this->widths[$key])) {
            $box                = imagettfbbox($size, 0, $this->font($bold), $text);
            $this->widths[$key] = $box[2] - $box[0];
        }

        return $this->widths[$key];
    }

    /** @return list<string> */
    private function wrap(string $text, int $width, int $size, bool $bold): array
    {
        $text = preg_replace('/[^\P{C}\n]/u', '', $text) ?? '';
        if (mb_strlen($text) > 30000) {
            throw new RuntimeException('Texte du ticket trop long.');
        }
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($this->textWidth($candidate, $size, $bold) <= $width) {
                    $line = $candidate;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $line    = '';
                }
                if ($this->textWidth($word, $size, $bold) <= $width) {
                    $line = $word;

                    continue;
                }
                foreach (mb_str_split($word) as $character) {
                    if ($line !== '' && $this->textWidth($line . $character, $size, $bold) > $width) {
                        $lines[] = $line;
                        $line    = '';
                    }
                    $line .= $character;
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }

    private function place(array &$commands, string $text, int $left, int $top, int $width, int $size, bool $bold, string $align = 'left'): void
    {
        if ($text === '') {
            return;
        }
        $measured = $this->textWidth($text, $size, $bold);
        $x        = $left + match ($align) {
            'center' => intdiv($width - $measured, 2), 'right' => $width - $measured, default => 0
        };
        $commands[] = ['type' => 'text', 'text' => $text, 'x' => $x, 'y' => $top + (int) ceil($size * 1.35), 'size' => $size, 'bold' => $bold, 'width' => $measured];
    }

    private function draw(array $plan, int $width, int $top, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, 0xFFFFFF);
        foreach ($plan['commands'] as $command) {
            if ($command['type'] === 'logo') {
                if ($command['y'] < $top + $height && $top < $command['y'] + $command['size']) {
                    $logo = imagecreatefromstring($this->logoBytes($command['data']));
                    if ($logo === false) {
                        throw new RuntimeException('Logo du ticket invalide.');
                    }
                    $ratio = min($command['size'] / imagesx($logo), $command['size'] / imagesy($logo));
                    imagecopyresampled($image, $logo, $command['x'], $command['y'] - $top, 0, 0, (int) floor(imagesx($logo) * $ratio), (int) floor(imagesy($logo) * $ratio), imagesx($logo), imagesy($logo));
                }
            } elseif ($command['type'] === 'rule') {
                if ($command['y'] >= $top && $command['y'] < $top + $height) {
                    imageline($image, $command['x'], $command['y'] - $top, $command['right'], $command['y'] - $top, 0);
                }
            } elseif ($top <= $command['y'] + $command['size'] && $top + $height > $command['y'] - $command['size'] * 2) {
                imagettftext($image, $command['size'], 0, $command['x'], $command['y'] - $top, 0, $this->font($command['bold']), $command['text']);
            }
        }

        return $image;
    }

    private function logoBytes(string $data): string
    {
        if (! str_starts_with($data, 'data:image/png;base64,') || strlen($data) > 300000) {
            throw new RuntimeException('Logo du ticket invalide.');
        }
        $bytes = base64_decode(substr($data, 22), true);
        $size  = $bytes === false ? false : @getimagesizefromstring($bytes);
        if ($size === false || $size[0] > 1024 || $size[1] > 1024 || $size[2] !== IMAGETYPE_PNG) {
            throw new RuntimeException('Logo du ticket invalide.');
        }

        return $bytes;
    }
}
