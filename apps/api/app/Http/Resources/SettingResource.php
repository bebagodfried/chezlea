<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class SettingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'key'         => $this->key,
            'value'       => $this->getCastedValue(),
            'type'        => $this->type,
            'group'       => $this->group,
            'label'       => $this->label,
            'description' => $this->description,
            'is_readonly' => $this->is_readonly,
        ];
    }
}
