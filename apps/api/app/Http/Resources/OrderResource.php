<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\Montant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $cancelled = (int) ($this->montant_annule_centimes ?? 0);
        $net       = in_array($this->status, ['cancelled', 'canceled'], true) ? 0 : max(0, Montant::centimes((string) $this->total) - Montant::centimes((string) ($this->remise ?? '0')) - $cancelled);
        $paid      = (int) ($this->montant_paye_centimes ?? 0);

        return [
            'uuid'      => $this->uuid,
            'id'        => $this->id,
            'table_id'  => $this->table_id,
            'table'     => $this->whenLoaded('table', fn () => $this->table?->label),
            'server_id' => $this->server_id,
            'server'    => $this->whenLoaded('server', fn () => $this->server ? [
                'id'       => $this->server->id,
                'uuid'     => $this->server->uuid,
                'name'     => trim($this->server->firstname . ' ' . $this->server->lastname) ?: $this->server->username,
                'username' => $this->server->username,
            ] : null),
            'type'            => $this->type,
            'status'          => $this->status,
            'total'           => $this->total,
            'remise'          => (string) ($this->remise ?? '0.00'),
            'solde'           => Montant::decimal(max(0, $net - $paid)),
            'montant_annule'  => Montant::decimal($cancelled),
            'a_rembourser'    => Montant::decimal(max(0, $paid - $net)),
            'commentaire'     => $this->commentaire,
            'date_validation' => $this->date_validation?->toISOString(),
            'created_at'      => $this->created_at?->toISOString(),
            'preparations'    => PreparationResource::collection($this->whenLoaded('preparations')),
            'items'           => OrderItemResource::collection($this->whenLoaded('orderItems')),
        ];
    }
}
