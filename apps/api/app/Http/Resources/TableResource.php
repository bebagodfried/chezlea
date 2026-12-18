<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TableResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid'        => $this->uuid,
            'id'          => $this->id,
            'active'      => $this->active,
            'available'   => (bool) $this->active && (int) ($this->open_orders_count ?? 0) === 0,
            'label'       => $this->label,
            'description' => $this->description,
        ];
    }
}
