<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PrintConfiguration;
use Symfony\Component\HttpFoundation\Response;

class PrintLayoutPreview
{
    /** @param list<array{key:string,type:string,destination:string,content:string,layout:array,guard:array}> $documents */
    public function response(array $documents, array $request): Response
    {
        $nonce = bin2hex(random_bytes(16));
        $html  = view('print.layout-preview', [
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
