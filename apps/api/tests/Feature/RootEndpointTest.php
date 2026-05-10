<?php

declare(strict_types=1);

test('root endpoint returns app info', function () {
    $this->getJson('/api/v1/')
        ->assertStatus(200)
        ->assertJsonStructure([
            'name', 'version', 'description',
            'author', 'maintainer', 'support',
            'license', 'license_url',
            'environment', 'timestamp',
        ])
        ->assertJsonFragment([
            'name'        => config('api.name'),
            'environment' => config('app.env'),
        ]);
});
