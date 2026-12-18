<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Article;
use App\Models\Familly;
use Illuminate\Database\Seeder;

class ArticleSeeder extends Seeder
{
    public function run(): void
    {
        $families = Familly::query()->pluck('id', 'name')->all();

        $legacyRenames = [
            // old name => [new name, family]
            ['old' => 'CHIKEN', 'new' => 'CHICKEN', 'family' => 'pizza'],
            ['old' => 'Coktail', 'new' => 'Cocktail', 'family' => 'sodas en canette'],
            ['old' => 'Coktail - VIP', 'new' => 'Cocktail - VIP', 'family' => 'sodas en canette'],
            ['old' => 'Coktail', 'new' => 'Cocktail', 'family' => 'sodas en bouteille'],
            ['old' => 'Coktail - VIP', 'new' => 'Cocktail - VIP', 'family' => 'sodas en bouteille'],
            ['old' => 'Chap Coktail', 'new' => 'Chap Cocktail', 'family' => 'sodas en bouteille'],
            ['old' => 'Chap Coktail - VIP', 'new' => 'Chap Cocktail - VIP', 'family' => 'sodas en bouteille'],
            ['old' => 'AWOUYO BOUTEILLE', 'new' => 'Awooyo', 'family' => 'bières en bouteille'],
            ['old' => 'CHAWARMA POUR 1000F', 'new' => 'Chawarma viande', 'family' => 'chawarma'],
            ['old' => 'CHAWARMA (VIANDE & JAMBON)', 'new' => 'Chawarma viande & jambon', 'family' => 'chawarma'],
            ['old' => 'HAMBURGER', 'new' => 'Burger', 'family' => 'hamburger'],
            ['old' => 'CHEESBURGER', 'new' => 'Cheese burger', 'family' => 'hamburger'],
            ['old' => 'DOUBLE HAMBURGER', 'new' => 'Double burger', 'family' => 'hamburger'],
            ['old' => 'DOUBLE CHEESBURGER', 'new' => 'Double cheese burger', 'family' => 'hamburger'],
        ];

        foreach ($legacyRenames as $rename) {
            $familyId = $families[$rename['family']] ?? null;
            if ($familyId === null) {
                continue;
            }

            $legacy = Article::query()
                ->where('name', $rename['old'])
                ->where('familly_id', $familyId)
                ->first();

            if ($legacy === null) {
                continue;
            }

            $current = Article::query()
                ->where('name', $rename['new'])
                ->where('familly_id', $familyId)
                ->first();

            if ($current !== null && $current->id !== $legacy->id) {
                $legacy->update(['active' => false]);
            } else {
                $legacy->update(['name' => $rename['new']]);
            }
        }

        $articles = [
            // boissons chaudes
            ['name' => 'Thé', 'price' => 500, 'family' => 'boissons chaudes', 'stock' => null],
            ['name' => 'Café Noir', 'price' => 500, 'family' => 'boissons chaudes', 'stock' => null],
            ['name' => 'Café au Lait', 'price' => 1000, 'family' => 'boissons chaudes', 'stock' => null],
            ['name' => 'Espresso', 'price' => 1500, 'family' => 'boissons chaudes', 'stock' => null],
            ['name' => 'Chocolat Chaud', 'price' => 1000, 'family' => 'boissons chaudes', 'stock' => null],
            // boissons importées
            ['name' => 'Heineken', 'price' => 1500, 'family' => 'boissons importées', 'stock' => null],
            ['name' => 'Heineken - VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => null],
            ['name' => 'Red Bull', 'price' => 1500, 'family' => 'boissons importées', 'stock' => 16],
            ['name' => 'Red Bull - VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => 16],
            ['name' => 'Desperados', 'price' => 1500, 'family' => 'boissons importées', 'stock' => 2],
            ['name' => 'Desperados - VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => 2],
            ['name' => 'Smirnoff', 'price' => 1500, 'family' => 'boissons importées', 'stock' => null],
            ['name' => 'Smirnoff - VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => null],
            ['name' => 'Jus 1 Litre', 'price' => 1500, 'family' => 'boissons importées', 'stock' => 75],
            ['name' => 'Jus 1 Litre - VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => 75],
            ['name' => 'Hollandia', 'price' => 1500, 'family' => 'boissons importées', 'stock' => 30],
            ['name' => 'Hollandia - VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => 30],
            ['name' => 'Vita Milk', 'price' => 800, 'family' => 'boissons importées', 'stock' => 12],
            ['name' => 'Vita Milk - VIP', 'price' => 1000, 'family' => 'boissons importées', 'stock' => 12],
            ['name' => 'Vin de Palme', 'price' => 600, 'family' => 'boissons importées', 'stock' => 48],
            ['name' => 'Vin de Palme - VIP', 'price' => 1000, 'family' => 'boissons importées', 'stock' => 48],
            ['name' => 'Jus extra', 'price' => 800, 'family' => 'boissons importées', 'stock' => 13],
            ['name' => 'Jus extra - VIP', 'price' => 1000, 'family' => 'boissons importées', 'stock' => 13],
            ['name' => 'DESPERADO CANNETTE', 'price' => 1500, 'family' => 'boissons importées', 'stock' => 21],
            ['name' => 'DESPERADO CANNETTE-VIP', 'price' => 2000, 'family' => 'boissons importées', 'stock' => 21],
            ['name' => 'PANACHE PETIT', 'price' => 500, 'family' => 'boissons importées', 'stock' => 50],
            ['name' => 'PANACHE PETIT-VIP', 'price' => 700, 'family' => 'boissons importées', 'stock' => 50],
            // sodas en canette
            ['name' => 'Coca', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 240],
            ['name' => 'Coca - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 240],
            ['name' => 'Sprite', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 72],
            ['name' => 'Sprite - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 72],
            ['name' => 'Fanta Orange', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 302],
            ['name' => 'Fanta Orange - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => null],
            ['name' => 'Malta', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 25],
            ['name' => 'Malta - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 25],
            ['name' => 'Cocktail', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 18],
            ['name' => 'Cocktail - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 18],
            ['name' => 'Malta Guinness', 'price' => 500, 'family' => 'sodas en canette', 'stock' => null],
            ['name' => 'Malta Guinness - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => null],
            ['name' => 'Ira', 'price' => 500, 'family' => 'sodas en canette', 'stock' => null],
            ['name' => 'Ira - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => null],
            ['name' => 'Schweppes', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 396],
            ['name' => 'Schweppes - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 396],
            ['name' => 'Chap cola', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 66],
            ['name' => 'Chap - VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => null],
            ['name' => 'CHAP COCKTAIL', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 66],
            ['name' => 'CHAP COCKTAIL-VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 66],
            ['name' => 'CHAP LIMONADE', 'price' => 500, 'family' => 'sodas en canette', 'stock' => 65],
            ['name' => 'CHAP LIMONADE-VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 65],
            ['name' => 'CHAP COLA-VIP', 'price' => 1000, 'family' => 'sodas en canette', 'stock' => 66],
            // sodas en bouteille
            ['name' => 'Coca', 'price' => 500, 'family' => 'sodas en bouteille', 'stock' => 4],
            ['name' => 'Coca - VIP', 'price' => 1000, 'family' => 'sodas en bouteille', 'stock' => 4],
            ['name' => 'Sprite', 'price' => 500, 'family' => 'sodas en bouteille', 'stock' => null],
            ['name' => 'Sprite - VIP', 'price' => 1000, 'family' => 'sodas en bouteille', 'stock' => null],
            ['name' => 'Cocktail', 'price' => 500, 'family' => 'sodas en bouteille', 'stock' => 18],
            ['name' => 'Cocktail - VIP', 'price' => 1000, 'family' => 'sodas en bouteille', 'stock' => 18],
            ['name' => 'Chap Cola', 'price' => 500, 'family' => 'sodas en bouteille', 'stock' => 66],
            ['name' => 'Chap Cola - VIP', 'price' => 1000, 'family' => 'sodas en bouteille', 'stock' => 66],
            ['name' => 'Chap Cocktail', 'price' => 500, 'family' => 'sodas en bouteille', 'stock' => 13],
            ['name' => 'Chap Cocktail - VIP', 'price' => 1000, 'family' => 'sodas en bouteille', 'stock' => 13],
            ['name' => 'XXL', 'price' => 1000, 'family' => 'sodas en bouteille', 'stock' => 6],
            ['name' => 'XXL - VIP', 'price' => 1500, 'family' => 'sodas en bouteille', 'stock' => 6],
            // bières en canette
            ['name' => 'Pils', 'price' => 700, 'family' => 'bières en canette', 'stock' => null],
            ['name' => 'Pils - VIP', 'price' => 1000, 'family' => 'bières en canette', 'stock' => null],
            ['name' => 'Beaufort', 'price' => 700, 'family' => 'bières en canette', 'stock' => 24],
            ['name' => 'Beaufort - VIP', 'price' => 1000, 'family' => 'bières en canette', 'stock' => 24],
            ['name' => 'Castel', 'price' => 700, 'family' => 'bières en canette', 'stock' => 8],
            ['name' => 'Castel - VIP', 'price' => 1000, 'family' => 'bières en canette', 'stock' => 8],
            ['name' => 'Djama Pilsner', 'price' => 700, 'family' => 'bières en canette', 'stock' => 73],
            ['name' => 'Djama Pilsner - VIP', 'price' => 1000, 'family' => 'bières en canette', 'stock' => 73],
            ['name' => 'Djama Lager', 'price' => 700, 'family' => 'bières en canette', 'stock' => 28],
            ['name' => 'Djama Lager - VIP', 'price' => 1000, 'family' => 'bières en canette', 'stock' => 28],
            ['name' => 'Beckers', 'price' => 700, 'family' => 'bières en canette', 'stock' => 31],
            ['name' => 'Beckers - VIP', 'price' => 1000, 'family' => 'bières en canette', 'stock' => 31],
            ['name' => 'Guinness', 'price' => 1000, 'family' => 'bières en canette', 'stock' => null],
            ['name' => 'Guinness - VIP', 'price' => 1500, 'family' => 'bières en canette', 'stock' => null],
            ['name' => 'DJAMA PANACHE', 'price' => 700, 'family' => 'bières en canette', 'stock' => 71],
            // bières en bouteille
            ['name' => 'Pils', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => 15],
            ['name' => 'Pils - VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => 15],
            ['name' => 'Beaufort', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => 13],
            ['name' => 'Beaufort - VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => 13],
            ['name' => 'Castel', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => null],
            ['name' => 'Castel - VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => null],
            ['name' => 'Djama Pilsner', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => 9],
            ['name' => 'Djama Pilsner - VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => 9],
            ['name' => 'Djama Lager', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => null],
            ['name' => 'Djama Lager - VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => null],
            ['name' => 'Beckers', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => null],
            ['name' => 'Beckers - VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => null],
            ['name' => 'Guinness', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => 15],
            ['name' => 'Guinness - VIP', 'price' => 1500, 'family' => 'bières en bouteille', 'stock' => 15],
            ['name' => 'Awooyo', 'price' => 1500, 'family' => 'bières en bouteille', 'stock' => 23],
            ['name' => 'Awooyo - VIP', 'price' => 2000, 'family' => 'bières en bouteille', 'stock' => 23],
            ['name' => 'LAGER', 'price' => 700, 'family' => 'bières en bouteille', 'stock' => 20],
            ['name' => 'LAGER-VIP', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => 20],
            ['name' => 'CHILL', 'price' => 1000, 'family' => 'bières en bouteille', 'stock' => 6],
            // eaux minérales
            ['name' => 'EAU PM', 'price' => 500, 'family' => 'eaux minérales', 'stock' => 31],
            ['name' => 'Petit modèle - VIP', 'price' => 700, 'family' => 'eaux minérales', 'stock' => 31],
            ['name' => 'EAU GM', 'price' => 1000, 'family' => 'eaux minérales', 'stock' => null],
            ['name' => 'EAU GM- VIP', 'price' => 1500, 'family' => 'eaux minérales', 'stock' => null],
            ['name' => 'EAU GAZEUSE', 'price' => 1000, 'family' => 'eaux minérales', 'stock' => 57],
            ['name' => 'EAU GAZEUSE -VIP', 'price' => 1500, 'family' => 'eaux minérales', 'stock' => 57],
            ['name' => 'EAU CRISTALINE -VIP', 'price' => 1000, 'family' => 'eaux minérales', 'stock' => 45],
            ['name' => 'EAU CRISTALINE', 'price' => 800, 'family' => 'eaux minérales', 'stock' => 45],
            // jus naturels
            ['name' => 'Ananas', 'price' => 1000, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Ananas - VIP', 'price' => 1500, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Orange', 'price' => 1000, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Orange - VIP', 'price' => 1500, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Mangue', 'price' => 1000, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Mangue - VIP', 'price' => 1500, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Pastèque', 'price' => 1000, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Pastèque - VIP', 'price' => 1500, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Corossol', 'price' => 1000, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Corossol - VIP', 'price' => 1500, 'family' => 'jus naturels', 'stock' => null],
            ['name' => 'Alangba', 'price' => 500, 'family' => 'jus naturels', 'stock' => 14],
            ['name' => 'Alangba - VIP', 'price' => 1000, 'family' => 'jus naturels', 'stock' => 14],
            ['name' => 'Gingembre', 'price' => 1000, 'family' => 'jus naturels', 'stock' => 1],
            ['name' => 'Gingembre - VIP', 'price' => 1500, 'family' => 'jus naturels', 'stock' => 1],
            // vins
            ['name' => 'Vin Rouge', 'price' => 7000, 'family' => 'vins', 'stock' => null],
            ['name' => 'Vin Rouge - VIP', 'price' => 8000, 'family' => 'vins', 'stock' => null],
            ['name' => 'Vin Blanc', 'price' => 7000, 'family' => 'vins', 'stock' => 4],
            ['name' => 'Vin Blanc - VIP', 'price' => 8000, 'family' => 'vins', 'stock' => 4],
            ['name' => 'Vin Rosé', 'price' => 5000, 'family' => 'vins', 'stock' => 6],
            ['name' => 'Vin Rosé - VIP', 'price' => 6000, 'family' => 'vins', 'stock' => 6],
            ['name' => 'Vin Mousseux', 'price' => 7000, 'family' => 'vins', 'stock' => 39],
            ['name' => 'Vin Mousseux - VIP', 'price' => 8000, 'family' => 'vins', 'stock' => 39],
            // liqueurs
            ['name' => 'Aperol - VIP', 'price' => 4000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Rhum Blanc - VIP', 'price' => 4000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Rhum Brun - VIP', 'price' => 4000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Martini Blanc - VIP', 'price' => 4000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Martini Rouge - VIP', 'price' => 4000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Pastis - VIP', 'price' => 4000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Red Label - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Tequila - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Baileys - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Ballantine\'s - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Glenmorangie - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Grant\'s - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Campari - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Jack Daniel\'s - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Jägermeister - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Jameson - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'J&B - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Malibu - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Vodka Absolut - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Graham\'s - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Gin - VIP', 'price' => 4500, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Hennessy - VIP', 'price' => 5000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Monkey Shoulder - VIP', 'price' => 5000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Tomatin - VIP', 'price' => 5000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Caol Ila - VIP', 'price' => 5000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Carlos - VIP', 'price' => 5000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Cointreau - VIP', 'price' => 5000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Black Label - VIP', 'price' => 6000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Chivas - VIP', 'price' => 6000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Dimple - VIP', 'price' => 6000, 'family' => 'liqueurs', 'stock' => null],
            ['name' => 'Glenfiddich - VIP', 'price' => 8000, 'family' => 'liqueurs', 'stock' => null],
            // cocktails alcoolisés
            ['name' => 'Mojito - VIP', 'price' => 3000, 'family' => 'cocktails alcoolisés', 'stock' => null],
            ['name' => 'Tropical Menthe - VIP', 'price' => 3000, 'family' => 'cocktails alcoolisés', 'stock' => null],
            ['name' => 'Bora Bora - VIP', 'price' => 3000, 'family' => 'cocktails alcoolisés', 'stock' => null],
            // cocktails sans alcool
            ['name' => 'Tropical Menthe - VIP', 'price' => 2500, 'family' => 'cocktails sans alcool', 'stock' => null],
            ['name' => 'Bora Bora - VIP', 'price' => 2500, 'family' => 'cocktails sans alcool', 'stock' => null],
            ['name' => 'Perroquet - VIP', 'price' => 2500, 'family' => 'cocktails sans alcool', 'stock' => null],
            // petit-déjeuner
            ['name' => 'Petit-déjeuner composé', 'price' => 2500, 'family' => 'petit-déjeuner', 'description' => 'Boisson chaude, omelette nature, crudités, pain et jus naturel.', 'stock' => null],
            ['name' => 'Omelette nature + pain', 'price' => 500, 'family' => 'petit-déjeuner', 'stock' => null],
            ['name' => 'Omelette aux légumes + jambon + fromage + pain', 'price' => 1500, 'family' => 'petit-déjeuner', 'stock' => null],
            // gourmandises
            ['name' => 'Sandwich', 'price' => 1000, 'family' => 'gourmandises', 'stock' => null],
            ['name' => 'Gaufres nature', 'price' => 1500, 'family' => 'gourmandises', 'stock' => null],
            ['name' => 'Crêpes nature', 'price' => 1500, 'family' => 'gourmandises', 'stock' => null],
            ['name' => 'Gaufres au chocolat ou confiture', 'price' => 2500, 'family' => 'gourmandises', 'stock' => null],
            ['name' => 'Crêpes au chocolat ou confiture', 'price' => 2500, 'family' => 'gourmandises', 'stock' => null],
            // pizza
            ['name' => 'LEA', 'price' => 5000, 'family' => 'pizza', 'description' => 'Crème fraîche, tomate fraîche, oignons, fromage, poivron, jambon, œuf et olives.', 'stock' => null],
            ['name' => 'LEA - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Crème fraîche, tomate fraîche, oignons, fromage, poivron, jambon, œuf et olives.', 'stock' => null],
            ['name' => 'SAHELIENNE', 'price' => 5500, 'family' => 'pizza', 'description' => 'Crème fraîche, bœuf épicé, oignon blanc, poivron, fromage et olives.', 'stock' => null],
            ['name' => 'SAHELIENNE - VIP', 'price' => 6500, 'family' => 'pizza', 'description' => 'Crème fraîche, bœuf épicé, oignon blanc, poivron, fromage et olives.', 'stock' => null],
            ['name' => '4 FROMAGES', 'price' => 6000, 'family' => 'pizza', 'description' => 'Tomate, mozzarella, emmental, bleu d\'Auvergne, chèvre frais et ail.', 'stock' => null],
            ['name' => '4 FROMAGES - VIP', 'price' => 7000, 'family' => 'pizza', 'description' => 'Tomate, mozzarella, emmental, bleu d\'Auvergne, chèvre frais et ail.', 'stock' => null],
            ['name' => 'PAYSANNE', 'price' => 6000, 'family' => 'pizza', 'description' => 'Crème fraîche, fromage, champignons, lardons poêlés, oignons blancs, œuf et olives.', 'stock' => null],
            ['name' => 'PAYSANNE - VIP', 'price' => 7000, 'family' => 'pizza', 'description' => 'Crème fraîche, fromage, champignons, lardons poêlés, oignons blancs, œuf et olives.', 'stock' => null],
            ['name' => 'PARADIS', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignons blancs et verts, poivrons, ail, jambon, merguez, chorizo, fromage, œuf et olives.', 'stock' => null],
            ['name' => 'PARADIS - VIP', 'price' => 7000, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignons blancs et verts, poivrons, ail, jambon, merguez, chorizo, fromage, œuf et olives.', 'stock' => null],
            ['name' => 'PARADIS PECHEUR', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignons blancs et verts, crevettes, calamars persillés, poivrons verts, ail, fromage et olives.', 'stock' => null],
            ['name' => 'PARADIS PECHEUR - VIP', 'price' => 7000, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignons blancs et verts, crevettes, calamars persillés, poivrons verts, ail, fromage et olives.', 'stock' => null],
            ['name' => 'CHICKEN', 'price' => 4000, 'family' => 'pizza', 'description' => 'Sauce tomate, poulet, fromage et olives.', 'stock' => null],
            ['name' => 'CHICKEN - VIP', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, poulet, fromage et olives.', 'stock' => null],
            ['name' => 'DESIR', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, poulet, oignon vert, olives et poivrons.', 'stock' => null],
            ['name' => 'DESIR - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, poulet, oignon vert, olives et poivrons.', 'stock' => null],
            ['name' => 'GOLDEN AFRICA', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, poulet, olives et crème fraîche.', 'stock' => null],
            ['name' => 'GOLDEN AFRICA - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, poulet, olives et crème fraîche.', 'stock' => null],
            ['name' => 'FERMIERE', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, blanc de poulet, chèvre, ail, poivron vert, fromage et olives.', 'stock' => null],
            ['name' => 'FERMIERE - VIP', 'price' => 6500, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, blanc de poulet, chèvre, ail, poivron vert, fromage et olives.', 'stock' => null],
            ['name' => 'PIC DAGOU', 'price' => 7000, 'family' => 'pizza', 'description' => 'Sauce tomate, viande, blanc de poulet, jambon, saucisse, fromages, crème fraîche et olives.', 'stock' => null],
            ['name' => 'PIC DAGOU - VIP', 'price' => 8000, 'family' => 'pizza', 'description' => 'Sauce tomate, viande, blanc de poulet, jambon, saucisse, fromages, crème fraîche et olives.', 'stock' => null],
            ['name' => 'MARGUERITA', 'price' => 3500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage et olives.', 'stock' => null],
            ['name' => 'MARGUERITA - VIP', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage et olives.', 'stock' => null],
            ['name' => 'CABANA', 'price' => 3700, 'family' => 'pizza', 'description' => 'Sauce tomate, saucisse, fromage et olives.', 'stock' => null],
            ['name' => 'CABANA - VIP', 'price' => 4700, 'family' => 'pizza', 'description' => 'Sauce tomate, saucisse, fromage et olives.', 'stock' => null],
            ['name' => 'FORESTIERE', 'price' => 3800, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons et olives.', 'stock' => null],
            ['name' => 'FORESTIERE - VIP', 'price' => 4800, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons et olives.', 'stock' => null],
            ['name' => 'AMERICAINE', 'price' => 3800, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, jambon et olives.', 'stock' => null],
            ['name' => 'AMERICAINE - VIP', 'price' => 4800, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, jambon et olives.', 'stock' => null],
            ['name' => 'PEPERONI', 'price' => 4000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, chorizo et olives.', 'stock' => null],
            ['name' => 'PEPERONI - VIP', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, chorizo et olives.', 'stock' => null],
            ['name' => 'PRINCE', 'price' => 4000, 'family' => 'pizza', 'description' => 'Crème fraîche, jambon, fromage et olives.', 'stock' => null],
            ['name' => 'PRINCE - VIP', 'price' => 5000, 'family' => 'pizza', 'description' => 'Crème fraîche, jambon, fromage et olives.', 'stock' => null],
            ['name' => 'ALEDJO', 'price' => 4000, 'family' => 'pizza', 'description' => 'Crème fraîche, oignons, poivron, tomate, fromage et olives.', 'stock' => null],
            ['name' => 'ALEDJO - VIP', 'price' => 5000, 'family' => 'pizza', 'description' => 'Crème fraîche, oignons, poivron, tomate, fromage et olives.', 'stock' => null],
            ['name' => 'PAZINI', 'price' => 4000, 'family' => 'pizza', 'description' => 'Sauce tomate, oignon, poivron, tomate fraîche, fromage et olives.', 'stock' => null],
            ['name' => 'PAZINI - VIP', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, oignon, poivron, tomate fraîche, fromage et olives.', 'stock' => null],
            ['name' => 'VEGETARIENNE (4 SEASONS)', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, oignons blancs et verts, poivron vert, ail et olives.', 'stock' => null],
            ['name' => 'VEGETARIENNE (4 SEASONS) - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, oignons blancs et verts, poivron vert, ail et olives.', 'stock' => null],
            ['name' => 'MASSANE', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, viande de bœuf, jambon, fromage et olives.', 'stock' => null],
            ['name' => 'MASSANE - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, viande de bœuf, jambon, fromage et olives.', 'stock' => null],
            ['name' => 'HAWAIENNE (FRUITEE)', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, ananas, crème, oignon vert et olives.', 'stock' => null],
            ['name' => 'HAWAIENNE (FRUITEE) - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, ananas, crème, oignon vert et olives.', 'stock' => null],
            ['name' => 'THONON', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, oignon, thon et olives.', 'stock' => null],
            ['name' => 'THONON - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, oignon, thon et olives.', 'stock' => null],
            ['name' => 'OCEANE', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, thon, oignon vert et olives.', 'stock' => null],
            ['name' => 'OCEANE - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, thon, oignon vert et olives.', 'stock' => null],
            ['name' => 'REINE', 'price' => 4400, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon et olives.', 'stock' => null],
            ['name' => 'REINE - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon et olives.', 'stock' => null],
            ['name' => 'PRINCESSE', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, jambon, oignon blanc, poivron, fromage et olives.', 'stock' => null],
            ['name' => 'PRINCESSE - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, jambon, oignon blanc, poivron, fromage et olives.', 'stock' => null],
            ['name' => 'RICHARD', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignon, œuf, piment vert, poivron, ail, fromage et olives.', 'stock' => null],
            ['name' => 'RICHARD - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignon, œuf, piment vert, poivron, ail, fromage et olives.', 'stock' => null],
            ['name' => 'BOLOGNAISE (SICILIENNE)', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, bœuf épicé, oignon blanc, poivron et olives.', 'stock' => null],
            ['name' => 'BOLOGNAISE (SICILIENNE) - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, bœuf épicé, oignon blanc, poivron et olives.', 'stock' => null],
            ['name' => 'TROPICALE', 'price' => 4500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, ananas, oignon vert et olives.', 'stock' => null],
            ['name' => 'TROPICALE - VIP', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, ananas, oignon vert et olives.', 'stock' => null],
            ['name' => 'ORIENTALE', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignon blanc, merguez, poivron vert, fromage et olives.', 'stock' => null],
            ['name' => 'ORIENTALE - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, champignons, oignon blanc, merguez, poivron vert, fromage et olives.', 'stock' => null],
            ['name' => '3 FROMAGES', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, mozzarella, emmental, bleu d\'Auvergne, ail et olives.', 'stock' => null],
            ['name' => '3 FROMAGES - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, mozzarella, emmental, bleu d\'Auvergne, ail et olives.', 'stock' => null],
            ['name' => 'BENJA', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, thon, oignon vert, olives et merguez.', 'stock' => null],
            ['name' => 'BENJA - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, thon, oignon vert, olives et merguez.', 'stock' => null],
            ['name' => 'ROYALE', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, crème fraîche, œuf et olives.', 'stock' => null],
            ['name' => 'ROYALE - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, crème fraîche, œuf et olives.', 'stock' => null],
            ['name' => 'FRUITS DE MER', 'price' => 5000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, crevettes, calamars persillés, ail et olives.', 'stock' => null],
            ['name' => 'FRUITS DE MER - VIP', 'price' => 6000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, crevettes, calamars persillés, ail et olives.', 'stock' => null],
            ['name' => 'ESPAGNOLE', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, chorizo et olives.', 'stock' => null],
            ['name' => 'ESPAGNOLE - VIP', 'price' => 6500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, chorizo et olives.', 'stock' => null],
            ['name' => 'CAZANOVA', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, merguez et olives.', 'stock' => null],
            ['name' => 'CAZANOVA - VIP', 'price' => 6500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, champignons, jambon, merguez et olives.', 'stock' => null],
            ['name' => 'MEXICAINE', 'price' => 5500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, haricots rouges, maïs, bœuf épicé, oignon blanc, poivron vert et olives.', 'stock' => null],
            ['name' => 'MEXICAINE - VIP', 'price' => 6500, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, haricots rouges, maïs, bœuf épicé, oignon blanc, poivron vert et olives.', 'stock' => null],
            ['name' => 'CAPRICCIOSA - VIP', 'price' => 9000, 'family' => 'pizza', 'description' => 'Sauce tomate, fromage, viande, champignons, chorizo, œuf, crème fraîche et olives.', 'stock' => null],
            // hamburger
            ['name' => 'Burger', 'price' => 1500, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Burger - VIP', 'price' => 2500, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Cheese burger', 'price' => 2000, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Cheese burger - VIP', 'price' => 3000, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Double burger', 'price' => 2200, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Double burger - VIP', 'price' => 3200, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Double cheese burger', 'price' => 3000, 'family' => 'hamburger', 'stock' => null],
            ['name' => 'Double cheese burger - VIP', 'price' => 4000, 'family' => 'hamburger', 'stock' => null],
            // chawarma
            ['name' => 'Chawarma viande', 'price' => 1500, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma viande - VIP', 'price' => 2500, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma poulet', 'price' => 2200, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma poulet - VIP', 'price' => 3000, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma végétarien', 'price' => 2000, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma végétarien - VIP', 'price' => 3000, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma fromage', 'price' => 2000, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma fromage - VIP', 'price' => 3000, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma viande & jambon', 'price' => 2200, 'family' => 'chawarma', 'stock' => null],
            ['name' => 'Chawarma viande & jambon - VIP', 'price' => 3200, 'family' => 'chawarma', 'stock' => null],
            // portions
            ['name' => 'Portion de viande', 'price' => 1000, 'family' => 'portions', 'stock' => null],
            ['name' => 'Portion de viande - VIP', 'price' => 2000, 'family' => 'portions', 'stock' => null],
            ['name' => 'Portion de frites', 'price' => 1000, 'family' => 'portions', 'stock' => null],
            ['name' => 'Portion de frites - VIP', 'price' => 2000, 'family' => 'portions', 'stock' => null],
            // accompagnement
            ['name' => 'ACCOMPAGNEMENT', 'price' => 0, 'family' => 'accompagnement', 'description' => 'Garniture au choix : riz blanc, riz gras, pommes sautées aux légumes, spaghetti, attiéké ou aloko.', 'stock' => null],
            // salades
            ['name' => 'Salade Togolaise', 'price' => 3000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, carotte, concombre, poivron, oignon, viande, thon, sardine et œuf.', 'stock' => null],
            ['name' => 'Salade Togolaise - VIP', 'price' => 4000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, carotte, concombre, poivron, oignon, viande, thon, sardine et œuf.', 'stock' => null],
            ['name' => 'Salade Niçoise', 'price' => 3000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, thon, poivron, oignon, œuf dur et olives noires.', 'stock' => null],
            ['name' => 'Salade Niçoise - VIP', 'price' => 4000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, thon, poivron, oignon, œuf dur et olives noires.', 'stock' => null],
            ['name' => 'Salade du Chef', 'price' => 2500, 'family' => 'salades', 'description' => 'Laitue, tomate, concombre, poivron, oignon, œuf et carotte râpée.', 'stock' => null],
            ['name' => 'Salade du Chef - VIP', 'price' => 3500, 'family' => 'salades', 'description' => 'Laitue, tomate, concombre, poivron, oignon, œuf et carotte râpée.', 'stock' => null],
            // potages
            ['name' => 'Soupe de poisson', 'price' => 5000, 'family' => 'potages', 'stock' => null],
            ['name' => 'Soupe de poisson - VIP', 'price' => 6000, 'family' => 'potages', 'stock' => null],
            ['name' => 'Soupe de poulet aux herbes aromatiques', 'price' => 5000, 'family' => 'potages', 'stock' => null],
            ['name' => 'Soupe de poulet aux herbes aromatiques - VIP', 'price' => 6000, 'family' => 'potages', 'stock' => null],
            ['name' => 'Soupe de carotte au gingembre', 'price' => 4000, 'family' => 'potages', 'stock' => null],
            ['name' => 'Soupe de carotte au gingembre - VIP', 'price' => 5000, 'family' => 'potages', 'stock' => null],
            // pâtes alimentaires
            ['name' => 'Spaghetti Riche', 'price' => 2500, 'family' => 'pâtes alimentaires', 'description' => 'Viande de bœuf, saucisse, omelette et légumes.', 'stock' => null],
            ['name' => 'Spaghetti Riche - VIP', 'price' => 3500, 'family' => 'pâtes alimentaires', 'description' => 'Viande de bœuf, saucisse, omelette et légumes.', 'stock' => null],
            ['name' => 'Spaghetti aux Légumes (Végétarien)', 'price' => 2500, 'family' => 'pâtes alimentaires', 'stock' => null],
            ['name' => 'Spaghetti aux Légumes (Végétarien) - VIP', 'price' => 3500, 'family' => 'pâtes alimentaires', 'stock' => null],
            ['name' => 'Spaghetti Bolognaise', 'price' => 3500, 'family' => 'pâtes alimentaires', 'stock' => null],
            ['name' => 'Spaghetti Bolognaise - VIP', 'price' => 4500, 'family' => 'pâtes alimentaires', 'stock' => null],
            ['name' => 'Penne Pesto', 'price' => 3500, 'family' => 'pâtes alimentaires', 'description' => 'Au choix : viande de bœuf ou poulet.', 'stock' => null],
            ['name' => 'Penne Pesto - VIP', 'price' => 4500, 'family' => 'pâtes alimentaires', 'description' => 'Au choix : viande de bœuf ou poulet.', 'stock' => null],
            ['name' => 'Spaghetti à la Crème Fraîche & Viande', 'price' => 4000, 'family' => 'pâtes alimentaires', 'stock' => null],
            ['name' => 'Spaghetti à la Crème Fraîche & Viande - VIP', 'price' => 5000, 'family' => 'pâtes alimentaires', 'stock' => null],
            // grillades
            ['name' => 'Poisson braisé', 'price' => 10000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Poisson braisé - VIP', 'price' => 11000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Poulet braisé (1/4)', 'price' => 5000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Poulet braisé (1/4) - VIP', 'price' => 6000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Brochette de bœuf aux légumes', 'price' => 5000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Brochette de bœuf aux légumes - VIP', 'price' => 6000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Sauté de bœuf aux légumes', 'price' => 5000, 'family' => 'grillades', 'stock' => null],
            ['name' => 'Sauté de bœuf aux légumes - VIP', 'price' => 6000, 'family' => 'grillades', 'stock' => null],
            // plats locaux
            ['name' => 'Akoumé sauce adémé', 'price' => 5000, 'family' => 'plats locaux', 'stock' => null],
            ['name' => 'Akoumé sauce adémé - VIP', 'price' => 6000, 'family' => 'plats locaux', 'stock' => null],
            ['name' => 'Sauce gboma goussi', 'price' => 5000, 'family' => 'plats locaux', 'stock' => null],
            ['name' => 'Sauce gboma goussi - VIP', 'price' => 6000, 'family' => 'plats locaux', 'stock' => null],
            ['name' => 'Fufu / sauce claire', 'price' => 5000, 'family' => 'plats locaux', 'description' => 'Au poulet bicyclette ou poisson fumé.', 'stock' => null],
            ['name' => 'Fufu / sauce claire - VIP', 'price' => 6000, 'family' => 'plats locaux', 'description' => 'Au poulet bicyclette ou poisson fumé.', 'stock' => null],
            ['name' => 'Fufu / sauce d\'arachide au poulet', 'price' => 5000, 'family' => 'plats locaux', 'stock' => null],
            ['name' => 'Fufu / sauce d\'arachide au poulet - VIP', 'price' => 6000, 'family' => 'plats locaux', 'stock' => null],
            ['name' => 'Moyo (yébessessi) au poisson', 'price' => 5000, 'family' => 'plats locaux', 'description' => 'Accompagné d\'Akoumé ou d\'Akpan.', 'stock' => null],
            ['name' => 'Moyo (yébessessi) au poisson - VIP', 'price' => 6000, 'family' => 'plats locaux', 'description' => 'Accompagné d\'Akoumé ou d\'Akpan.', 'stock' => null],
            // assiette gourmande
            ['name' => 'Frites Gigottin', 'price' => 3500, 'family' => 'assiette gourmande', 'description' => 'Chips au fromage, frites et ailerons. Servi chaud et croustillant à partager.', 'stock' => null],
            ['name' => 'Frites Gigottin - VIP', 'price' => 4500, 'family' => 'assiette gourmande', 'description' => 'Chips au fromage, frites et ailerons. Servi chaud et croustillant à partager.', 'stock' => null],
            // desserts
            ['name' => 'Ananas en pirogue & salade de fruits', 'price' => 2000, 'family' => 'desserts', 'description' => 'Fruits tropicaux frais préparés minute.', 'stock' => null],
            ['name' => 'Ananas en pirogue & salade de fruits - VIP', 'price' => 3000, 'family' => 'desserts', 'description' => 'Fruits tropicaux frais préparés minute.', 'stock' => null],
        ];

        foreach ($articles as $article) {
            $familyId = $families[$article['family']] ?? null;

            if ($familyId === null) {
                continue;
            }

            Article::query()->updateOrCreate(
                ['name' => $article['name'], 'familly_id' => $familyId],
                [
                    'price'           => $article['price'],
                    'description'     => $article['description'] ?? null,
                    'stock'           => $article['stock'] ?? null,
                    'active'          => true,
                    'unit'            => 'pièce',
                    'stock_threshold' => 5,
                ],
            );
        }
    }
}
