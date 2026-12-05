<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid'               => $this->uuid,
            'id'                 => $this->id,
            'article_id'         => $this->article_id,
            'name'               => $this->designation ?? $this->whenLoaded('article', fn () => $this->article?->name),
            'annule_le'          => $this->annule_le?->toISOString(),
            'commentaire'        => $this->commentaire,
            'bon_preparation_id' => $this->bon_preparation_id,
            'quantity'           => $this->quantity,
            'price'              => $this->price,
            'status'             => $this->status,
        ];
    }
}
