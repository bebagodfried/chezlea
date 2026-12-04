<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Familly;
use Illuminate\Database\Seeder;

class FamilySeeder extends Seeder
{
    public function run(): void
    {
        $families = [
            ['name' => 'boisson', 'description' => 'boisson'],
            ['name' => 'hamburger', 'description' => 'hamburger'],
            ['name' => 'chawarma', 'description' => 'chawarma'],
            ['name' => 'jus', 'description' => 'jus'],
            ['name' => 'pizza', 'description' => 'pizza'],
            ['name' => 'accompagnement', 'description' => 'accompagnement'],
            ['name' => 'canette bb', 'description' => 'canette bb'],
            ['name' => 'bouteille bb', 'description' => 'bouteille bb'],
        ];

        foreach ($families as $family) {
            Familly::query()->updateOrCreate(['name' => $family['name']], $family);
        }
    }
}
