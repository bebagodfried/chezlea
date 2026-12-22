<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PrintConfiguration;
use Symfony\Component\HttpFoundation\Response;

class PrintLayoutPreview
{
    public function __construct(private EscPosRenderer $renderer) {}

    /** @param list<array{key:string,type:string,destination:string,content:string,layout:array,guard:array}> $documents */
    public function response(array $documents, array $request): Response
    {
        $nonce     = bin2hex(random_bytes(16));
        $documents = array_map(function (array $document): array {
            $image = $this->renderer->preview($document['layout'], 576);
            ob_start();
            imagepng($image);
            $png = ob_get_clean();
            imagedestroy($image);

            return [...$document, 'preview_image' => 'data:image/png;base64,' . base64_encode($png === false ? '' : $png)];
        }, $documents);
        $html = view('print.layout-preview', [
            'documents'       => $documents,
            'nonce'           => $nonce,
            'networkPrinting' => PrintConfiguration::current()->mode === 'network',
            'networkDocument' => $request,
        ])->render();

        return response($html)
            ->header('Content-Security-Policy', "default-src 'none'; connect-src 'self'; style-src 'nonce-{$nonce}'; img-src 'self' data:; script-src 'nonce-{$nonce}'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
