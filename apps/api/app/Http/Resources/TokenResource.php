<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TokenResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'access_token'  => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'token_type'    => 'Bearer',
            'expires_in'    => config('sanctum.ttl_access') * 60,
            'user'          => [
                'id'        => $this->user->id,
                'username'  => $this->user->username,
                'firstname' => $this->user->firstname,
                'lastname'  => $this->user->lastname,
                'email'     => $this->user->email,
            ],
        ];
    }
}
