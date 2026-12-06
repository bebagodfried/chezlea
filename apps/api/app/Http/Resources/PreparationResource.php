<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PreparationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id, 'uuid' => $this->uuid, 'order_id' => $this->order_id, 'numero' => $this->numero,
            'status'     => $this->status, 'commentaire' => $this->commentaire,
            'emise_le'   => $this->emise_le?->toISOString(), 'preparee_le' => $this->preparee_le?->toISOString(),
            'prete_le'   => $this->prete_le?->toISOString(), 'servie_le' => $this->servie_le?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'print_key'  => $this->whenLoaded('impressions', fn () => $this->impressions->firstWhere('type', 'bon_cuisine')?->cle_idempotence),
            'items'      => OrderItemResource::collection($this->whenLoaded('items')),
            'order'      => $this->whenLoaded('order', fn (): array => [
                'id'        => $this->order->id, 'uuid' => $this->order->uuid, 'type' => $this->order->type,
                'table'     => $this->order->table?->label, 'status' => $this->order->status,
                'server_id' => $this->order->server_id, 'commentaire' => $this->order->commentaire,
                'server'    => trim(($this->order->server?->firstname ?? '') . ' ' . ($this->order->server?->lastname ?? '')) ?: $this->order->server?->username,
            ]),
        ];
    }
}
