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
            'id'         => $this->id,
            'article_id' => $this->article_id,
            'name'       => $this->whenLoaded('article', fn () => $this->article?->name),
            'quantity'   => $this->quantity,
            'price'      => $this->price,
            'status'     => $this->status,
        ];
    }
}
