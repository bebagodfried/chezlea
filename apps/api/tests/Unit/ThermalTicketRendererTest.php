<?php

declare(strict_types=1);

use App\Services\EscPosRenderer;
use App\Services\ThermalTicketLayout;

function thermalPreviewSample(string $type): array
{
    $layout = new ThermalTicketLayout(match ($type) {
        'kitchen' => 'BON CUISINE', 'table' => 'TICKET DE TABLE', default => 'TICKET CLIENT'
    }, $type === 'receipt' ? App\Support\ReceiptBranding::details() : null);
    if ($type === 'receipt') {
        $layout->tableRow(['Réf.', 'Désignation', 'P.U.', 'P.T.'], true)->tableRow(['12', '2 × Canette', '500 FCFA', '1 000 FCFA']);
    }
    $layout->text('Commande #128 — Bon n° 2', 'normal', true)
        ->text('08/12/2026 18:35', 'small')
        ->text('Terrasse 04', 'heading', true, 'center')
        ->text('Serveur : Alice Service', 'small');
    if ($type === 'receipt') {
        $layout->text('Caissier : Marie', 'small');
    }
    $layout->rule()->columns('Qté / Article', $type === 'kitchen' ? '' : 'Montant', false, 'small')
        ->item(2, 'Pizza quatre fromages et supplément champignons', $type === 'kitchen' ? null : '8 000 FCFA', 'Mozzarella, chèvre, emmental et gorgonzola.', 'Sans piment ; bien cuite')
        ->item(1, 'Poulet braisé avec accompagnement au choix', $type === 'kitchen' ? null : '3 500 FCFA', null, 'Sauce à part');
    if ($type !== 'kitchen') {
        $layout->item(2, 'Canette BEKERS', '1 000 FCFA');
        $layout->rule()->columns($type === 'table' ? 'RESTE À PAYER' : 'TOTAL ENCAISSÉ', '12 500 FCFA', true);
        if ($type === 'receipt') {
            $layout->columns('Espèces reçues', '15 000 FCFA')->columns('Monnaie rendue', '2 500 FCFA', true);
        }
        $layout->rule()->text($type === 'table' ? 'Ne vaut pas reçu de paiement' : 'Merci de votre visite', 'small', false, 'center');
    }

    return $layout->snapshot();
}

it('centers headings, wraps articles and aligns amounts without overlap', function (int $width): void {
    $renderer = app(EscPosRenderer::class);
    $plan     = $renderer->layout(thermalPreviewSample('receipt'), $width);
    $rows     = [];
    foreach ($plan['commands'] as $command) {
        if ($command['type'] !== 'text') {
            continue;
        }
        expect($command['x'])->toBeGreaterThanOrEqual(16);
        expect($command['x'] + $command['width'])->toBeLessThanOrEqual($width - 16);
        expect($command['y'])->toBeLessThan($plan['height']);
        $rows[$command['y']][] = $command;
        if ($command['text'] === 'CHEZ LÉA') {
            expect(abs($command['x'] + $command['width'] / 2 - $width / 2))->toBeLessThanOrEqual(1);
            expect($command['bold'])->toBeTrue();
        }
        if (in_array($command['text'], ['12 500 FCFA', '15 000 FCFA', '2 500 FCFA'], true)) {
            expect($command['x'] + $command['width'])->toBe($width - 16);
        }
    }
    foreach ($rows as $commands) {
        usort($commands, fn ($a, $b) => $a['x'] <=> $b['x']);
        for ($i = 1; $i < count($commands); $i++) {
            expect($commands[$i - 1]['x'] + $commands[$i - 1]['width'])->toBeLessThan($commands[$i]['x']);
        }
    }
})->with([416, 576]);

it('prints exactly the raster used by the preview across band boundaries', function (string $type, int $width): void {
    $renderer = app(EscPosRenderer::class);
    $document = thermalPreviewSample($type);
    $preview  = $renderer->preview($document, $width);
    $bytes    = $renderer->render($document, $width, true);
    expect(substr($bytes, 0, 2))->toBe("\x1b\x40");
    $offset     = 2;
    $top        = 0;
    $mismatches = 0;
    while (substr($bytes, $offset, 4) === "\x1d\x76\x30\x00") {
        $header = unpack('vstride/vheight', substr($bytes, $offset + 4, 4));
        expect($header['stride'] * 8)->toBe($width);
        $offset += 8;
        for ($y = 0; $y < $header['height']; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = (ord($bytes[$offset + $y * $header['stride'] + intdiv($x, 8)]) & (128 >> ($x % 8))) !== 0;
                $rgb   = imagecolorat($preview, $x, $top + $y);
                $black = (($rgb >> 16) & 255) + (($rgb >> 8) & 255) + ($rgb & 255) < 384;
                if ($pixel !== $black) {
                    $mismatches++;
                }
            }
        }
        $offset += $header['stride'] * $header['height'];
        $top += $header['height'];
    }
    expect($top)->toBe(imagesy($preview));
    expect($mismatches)->toBe(0);
    expect(substr($bytes, $offset))->toBe("\x1b\x64\x04\x1d\x56\x42\x00");
    if ($directory = getenv('THERMAL_PREVIEW_DIR')) {
        if (! is_dir($directory)) {
            mkdir($directory, 0770, true);
        }
        imagepng($preview, $directory . '/' . $type . '-' . $width . '.png');
    }
})->with([['kitchen', 416], ['kitchen', 576], ['table', 416], ['table', 576], ['receipt', 416], ['receipt', 576]]);

it('bounds very long words quantities and large amounts in both paper sizes', function (int $width): void {
    $document = (new ThermalTicketLayout('DUPLICATA'))->item(1000000, str_repeat('TrèsLongNomÉ', 25), '999 999 999 999 FCFA')->snapshot();
    foreach (app(EscPosRenderer::class)->layout($document, $width)['commands'] as $command) {
        if ($command['type'] === 'text') {
            expect($command['x'])->toBeGreaterThanOrEqual(16);
            expect($command['x'] + $command['width'])->toBeLessThanOrEqual($width - 16);
        }
    }
})->with([416, 576]);

it('keeps historical text formatted without changing its numbers', function (): void {
    $content = "CHEZ LÉA\nTICKET CLIENT\nCommande #1\n2 × Riz épicé\nTOTAL ENCAISSÉ : 1500.00 FCFA\nMONNAIE RENDUE : 500.00 FCFA";
    $plan    = app(EscPosRenderer::class)->layout($content, 576);
    $texts   = collect($plan['commands'])->where('type', 'text')->pluck('text')->all();
    expect($texts)->toContain('1500.00 FCFA', '500.00 FCFA', '2 × Riz épicé');
    expect(ThermalTicketLayout::money('1234567.50'))->toBe('1 234 567,50 FCFA');
});
