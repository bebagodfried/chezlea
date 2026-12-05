<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'uuid'              => $this->uuid,
            'id'                => $this->id,
            'username'          => $this->username,
            'firstname'         => $this->firstname,
            'lastname'          => $this->lastname,
            'email'             => $this->email,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'active'            => $this->active,
            'two_fa_enabled'    => $this->two_fa_enabled,
            'roles'             => $this->getRoleNames(),
            'permissions'       => $this->getAllPermissions()->pluck('name'),
        ];
    }
}
