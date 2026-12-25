<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class NetworkPrintTransferException extends RuntimeException
{
    public function __construct(public readonly bool $uncertain, ?string $detail = null)
    {
        $message = $uncertain ? 'Envoi incertain : vérifiez le papier avant tout duplicata.' : 'Connexion impossible : vérifiez l’adresse et l’imprimante.';

        parent::__construct($detail === null ? $message : $message . ' Détail TCP : ' . $detail);
    }
}
