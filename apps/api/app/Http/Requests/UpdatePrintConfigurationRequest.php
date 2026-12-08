<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\NetworkPrinterTransport;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePrintConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') && ! $this->user()?->hasRole('superviseur');
    }

    public function rules(): array
    {
        return [
            'mode'             => ['required', 'in:browser,network'],
            'printers'         => ['present', 'array:caisse,cuisine'],
            'printers.caisse'  => ['required_if:mode,network', 'array:host,port,dots,cut'],
            'printers.cuisine' => ['required_if:mode,network', 'array:host,port,dots,cut'],
            'printers.*.host'  => ['required', 'ipv4', function (string $attribute, mixed $value, Closure $fail): void {
                if (! NetworkPrinterTransport::isPrivateAddress((string) $value)) {
                    $fail('Utilisez une adresse IPv4 privée du réseau local (10.x, 172.16–31.x ou 192.168.x).');
                }
            }],
            'printers.*.port' => ['required', 'integer', 'between:1,65535'],
            'printers.*.dots' => ['required', 'integer', 'in:416,576'],
            'printers.*.cut'  => ['required', 'boolean'],
        ];
    }
}
