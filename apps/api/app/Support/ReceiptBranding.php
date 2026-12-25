<?php

declare(strict_types=1);

namespace App\Support;

final class ReceiptBranding
{
    /** @return array{logo:string, lines:list<string>} */
    public static function details(): array
    {
        return [
            'logo'  => 'data:image/png;base64,' . base64_encode(file_get_contents(resource_path('views/print/brand-logo.png'))),
            'lines' => ['NIF : ' . config('receipt.nif'), 'Tél. : ' . config('receipt.telephone'), 'Adresse : ' . config('receipt.address')],
        ];
    }
}
