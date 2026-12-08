<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class NetworkPrintTransferException extends RuntimeException
{
    public function __construct(public readonly bool $uncertain)
    {
        parent::__construct($uncertain ? 'Envoi incertain : vérifiez le papier avant tout duplicata.' : 'Connexion impossible : vérifiez l’adresse et l’imprimante.');
    }
}
