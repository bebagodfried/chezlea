<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Familly;
use Illuminate\Database\Seeder;

class FamilySeeder extends Seeder
{
    public function run(): void
    {
        $families = [
            ['name' => 'boisson', 'description' => 'Boissons'],
            ['name' => 'boissons chaudes', 'description' => 'Boissons chaudes'],
            ['name' => 'boissons importées', 'description' => 'Boissons importées'],
            ['name' => 'sodas en canette', 'description' => 'Sodas en canette'],
            ['name' => 'sodas en bouteille', 'description' => 'Sodas en bouteille'],
            ['name' => 'bières en canette', 'description' => 'Bières en canette'],
            ['name' => 'bières en bouteille', 'description' => 'Bières en bouteille'],
            ['name' => 'eaux minérales', 'description' => 'Eaux minérales'],
            ['name' => 'jus', 'description' => 'Jus et boissons fruitées'],
            ['name' => 'jus naturels', 'description' => 'Jus naturels'],
            ['name' => 'vins', 'description' => 'Vins'],
            ['name' => 'liqueurs', 'description' => 'Liqueurs et spiritueux'],
            ['name' => 'cocktails alcoolisés', 'description' => 'Cocktails alcoolisés'],
            ['name' => 'cocktails sans alcool', 'description' => 'Cocktails sans alcool'],
            ['name' => 'petit-déjeuner', 'description' => 'Petit-déjeuner'],
            ['name' => 'gourmandises', 'description' => 'Gourmandises et pause matinale'],
            ['name' => 'pizza', 'description' => 'Pizzas'],
            ['name' => 'hamburger', 'description' => 'Burgers'],
            ['name' => 'chawarma', 'description' => 'Chawarmas'],
            ['name' => 'portions', 'description' => 'Portions et accompagnements'],
            ['name' => 'accompagnement', 'description' => 'Garnitures au choix'],
            ['name' => 'salades', 'description' => 'Salades'],
            ['name' => 'potages', 'description' => 'Potages et soupes maison'],
            ['name' => 'pâtes alimentaires', 'description' => 'Pâtes alimentaires'],
            ['name' => 'grillades', 'description' => 'Poissons, viandes et volailles'],
            ['name' => 'plats locaux', 'description' => 'Plats locaux'],
            ['name' => 'assiette gourmande', 'description' => 'Assiettes gourmandes à partager'],
            ['name' => 'desserts', 'description' => 'Desserts'],
        ];

        $renamedFamilies = [
            'sucreries cannette'  => ['name' => 'sodas en canette', 'description' => 'Sodas en canette'],
            'sucreries bouteille' => ['name' => 'sodas en bouteille', 'description' => 'Sodas en bouteille'],
            'bierre cannette'     => ['name' => 'bières en canette', 'description' => 'Bières en canette'],
            'bierre bouteille'    => ['name' => 'bières en bouteille', 'description' => 'Bières en bouteille'],
        ];

        foreach ($renamedFamilies as $legacyName => $familyData) {
            $legacyFamily = Familly::query()->where('name', $legacyName)->first();
            if ($legacyFamily === null) {
                continue;
            }

            $currentFamily = Familly::query()->where('name', $familyData['name'])->first();
            if ($currentFamily === null) {
                $legacyFamily->update($familyData);

                continue;
            }

            if ($currentFamily->id !== $legacyFamily->id) {
                Article::query()
                    ->where('familly_id', $legacyFamily->id)
                    ->update(['familly_id' => $currentFamily->id]);
                $legacyFamily->delete();
            }
        }

        foreach ($families as $family) {
            Familly::query()->updateOrCreate(['name' => $family['name']], $family);
        }
    }
}
