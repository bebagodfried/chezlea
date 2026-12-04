<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'table_id'        => $this->table_id,
            'table'           => $this->whenLoaded('table', fn () => $this->table?->label),
            'server_id'       => $this->server_id,
            'type'            => $this->type,
            'status'          => $this->status,
            'total'           => $this->total,
            'commentaire'     => $this->commentaire,
            'date_validation' => $this->date_validation?->toISOString(),
            'created_at'      => $this->created_at?->toISOString(),
            'items'           => OrderItemResource::collection($this->whenLoaded('orderItems')),
        ];
    }
}
