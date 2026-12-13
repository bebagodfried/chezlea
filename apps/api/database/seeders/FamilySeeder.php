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

            ['name' => 'sucreries cannette', 'description' => 'sucreries cannette'],
            ['name' => 'bierre cannette', 'description' => 'bierre cannette'],

            ['name' => 'sucreries bouteille', 'description' => 'sucreries bouteille'],
            ['name' => 'bierre bouteille', 'description' => 'bierre bouteille'],

            ['name' => 'salades', 'description' => 'Salades'],
            ['name' => 'potages', 'description' => 'Potages et soupes maison'],
            ['name' => 'pâtes alimentaires', 'description' => 'Pâtes alimentaires'],
            ['name' => 'grillades', 'description' => 'Poissons, viandes et volailles'],
            ['name' => 'plats locaux', 'description' => 'Plats locaux'],
            ['name' => 'desserts', 'description' => 'Desserts'],
            ['name' => 'assiette gourmande', 'description' => 'Assiettes gourmandes à partager'],
        ];

        foreach ($families as $family) {
            Familly::query()->updateOrCreate(['name' => $family['name']], $family);
        }
    }
}
