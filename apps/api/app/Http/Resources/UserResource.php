<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class UserResource extends JsonApiResource
{
    /**
     * The resource's attributes.
     */
    public $attributes = [
        'username',
        'firstname',
        'lastname',
        'email',
        'active',
    ];

    /**
     * The resource's relationships.
     */
    public $relationships = [
        // ...
    ];
}
