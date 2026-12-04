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
        $articles = [
            ['name' => 'CHAWARMA POUR 1000F', 'price' => 1000, 'family' => 'chawarma'],
            ['name' => 'CHAWARMA (VIANDE & JAMBON)', 'price' => 1500, 'family' => 'chawarma'],
            ['name' => 'HAMBURGER', 'price' => 1000, 'family' => 'hamburger'],
            ['name' => 'DOUBLE HAMBURGER', 'price' => 1500, 'family' => 'hamburger'],
            ['name' => 'CHEESBURGER', 'price' => 1200, 'family' => 'hamburger'],
            ['name' => 'DOUBLE CHEESBURGER', 'price' => 2000, 'family' => 'hamburger'],
            ['name' => 'PIC DAGOU', 'price' => 6000, 'family' => 'pizza'],
            ['name' => 'FERMIERE', 'price' => 4500, 'family' => 'pizza'],
            ['name' => 'GOLDEN AFRICA', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'DESIR', 'price' => 3400, 'family' => 'pizza'],
            ['name' => 'CHIKEN', 'price' => 3000, 'family' => 'pizza'],
            ['name' => 'PARADIS PECHEUR', 'price' => 5000, 'family' => 'pizza'],
            ['name' => 'PARADIS', 'price' => 5000, 'family' => 'pizza'],
            ['name' => 'PAYSANNE', 'price' => 5000, 'family' => 'pizza'],
            ['name' => '4 FROMAGES', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'SAHELIENNE', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'LEA', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'MEXICAINE', 'price' => 4500, 'family' => 'pizza'],
            ['name' => 'CAZANOVA', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'ESPAGNOLE', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'FRUITS DE MER', 'price' => 4000, 'family' => 'pizza'],
            ['name' => 'ROYALE', 'price' => 3900, 'family' => 'pizza'],
            ['name' => 'BENJA', 'price' => 3800, 'family' => 'pizza'],
            ['name' => '3 FROMAGES', 'price' => 3700, 'family' => 'pizza'],
            ['name' => 'ORIENTALE', 'price' => 3700, 'family' => 'pizza'],
            ['name' => 'AMIGO', 'price' => 3500, 'family' => 'pizza'],
            ['name' => 'PROVENCALE', 'price' => 3500, 'family' => 'pizza'],
            ['name' => 'TROPICALE', 'price' => 3500, 'family' => 'pizza'],
            ['name' => 'BOLOGNAISE (SICILIENNE)', 'price' => 3500, 'family' => 'pizza'],
            ['name' => 'RICHARD', 'price' => 3500, 'family' => 'pizza'],
            ['name' => 'PRINCESSE', 'price' => 3500, 'family' => 'pizza'],
            ['name' => 'AMORE', 'price' => 3400, 'family' => 'pizza'],
            ['name' => 'REINE', 'price' => 3400, 'family' => 'pizza'],
            ['name' => 'OCEANE', 'price' => 3400, 'family' => 'pizza'],
            ['name' => 'THONON', 'price' => 3400, 'family' => 'pizza'],
            ['name' => 'HAWAIENNE (FRUITEE)', 'price' => 3400, 'family' => 'pizza'],
            ['name' => 'MASSANE', 'price' => 3200, 'family' => 'pizza'],
            ['name' => 'VEGETARIENNE (4 SEASONS)', 'price' => 3200, 'family' => 'pizza'],
            ['name' => 'PAZINI', 'price' => 3000, 'family' => 'pizza'],
            ['name' => 'ALEDJO', 'price' => 3000, 'family' => 'pizza'],
            ['name' => 'PRINCE', 'price' => 3000, 'family' => 'pizza'],
            ['name' => 'AMERICAINE', 'price' => 2800, 'family' => 'pizza'],
            ['name' => 'CABANA', 'price' => 2800, 'family' => 'pizza'],
            ['name' => 'FORESTIERE', 'price' => 2700, 'family' => 'pizza'],
            ['name' => 'LINGO', 'price' => 2500, 'family' => 'pizza'],
            ['name' => 'ALBASSA', 'price' => 2500, 'family' => 'pizza'],
            ['name' => 'MARGUERITA POUR 2000', 'price' => 2000, 'family' => 'pizza'],
            ['name' => 'MARGUERITA POUR 3000', 'price' => 3000, 'family' => 'pizza'],
            ['name' => 'ACCOMPAGNEMENT', 'price' => 0, 'family' => 'accompagnement'],
            ['name' => 'COCA COLA CANETTE', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'SPRITE CANETTE', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'FANTA CANETTE', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'COCKTAIL CANETTE', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'MALTA CANETTE', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'SPORT ACTIF CANETTE', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'PILS BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            ['name' => 'FLAG BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            ['name' => 'LAGER BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            ['name' => 'EKU BOUTEILLE', 'price' => 800, 'family' => 'bouteille bb'],
            ['name' => 'AWOUYO BOUTEILLE', 'price' => 700, 'family' => 'bouteille bb'],
            ['name' => 'BEAU FORT BOUTEILLE', 'price' => 650, 'family' => 'bouteille bb'],
            ['name' => 'DOPPEL BOUTEILLE', 'price' => 650, 'family' => 'bouteille bb'],
            ['name' => 'CASTEL BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'GUINESS BOUTEILLE', 'price' => 700, 'family' => 'bouteille bb'],
            ['name' => 'XXL BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            ['name' => 'TONIC BOUTEILLE', 'price' => 400, 'family' => 'bouteille bb'],
            ['name' => 'COCA COLA BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'AGRUME BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'COCKTAIL BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'POM POM BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'RACINE BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'CHILL BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            ['name' => 'K.O', 'price' => 1000, 'family' => 'canette bb'],
            ['name' => 'GRAND SPORTIF GM', 'price' => 800, 'family' => 'canette bb'],
            ['name' => 'VANPUR', 'price' => 600, 'family' => 'canette bb'],
            ['name' => 'VANPUR MALT', 'price' => 700, 'family' => 'canette bb'],
            ['name' => 'PANACHE POUR 500', 'price' => 500, 'family' => 'canette bb'],
            ['name' => 'BIERE IMPPRTEE', 'price' => 500, 'family' => 'canette bb'],
            ['name' => 'BECKERS', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'GRAND SPORTIF PM', 'price' => 600, 'family' => 'canette bb'],
            ['name' => 'FRUITTELLI', 'price' => 1000, 'family' => 'jus'],
            ['name' => 'LAIT HOLOUDIA', 'price' => 1200, 'family' => 'jus'],
            ['name' => 'ORIGIN GM', 'price' => 1000, 'family' => 'jus'],
            ['name' => 'ORIGIN PM', 'price' => 600, 'family' => 'jus'],
            ['name' => 'SMINORF', 'price' => 700, 'family' => 'jus'],
            ['name' => 'FIRSTY PM', 'price' => 500, 'family' => 'jus'],
            ['name' => 'FIRSTY GM', 'price' => 800, 'family' => 'jus'],
            ['name' => 'VIDALE GM', 'price' => 500, 'family' => 'jus'],
            ['name' => 'VIDALE PM', 'price' => 200, 'family' => 'jus'],
            ['name' => 'PANACHE POUR 250', 'price' => 250, 'family' => 'jus'],
            ['name' => 'DESPERADO', 'price' => 1000, 'family' => 'jus'],
            ['name' => 'RED BULL', 'price' => 800, 'family' => 'jus'],
            ['name' => 'YEP JUS', 'price' => 600, 'family' => 'jus'],
            ['name' => 'EXCELLENCE', 'price' => 1300, 'family' => 'jus'],
            ['name' => 'DJAMA PILS', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'DJAMA LAGER', 'price' => 500, 'family' => 'bouteille bb'],
            ['name' => 'CHAP COCKTAIL', 'price' => 400, 'family' => 'canette bb'],
            ['name' => 'CHAP LIMONADE', 'price' => 300, 'family' => 'canette bb'],
            ['name' => 'CHAP COCA', 'price' => 300, 'family' => 'canette bb'],
            ['name' => 'DJAMA PANACHE', 'price' => 400, 'family' => 'canette bb'],
        ];

        foreach ($articles as $article) {
            $familyId = $families[$article['family']] ?? null;
            if ($familyId === null) {
                continue;
            }
            Article::query()->updateOrCreate(
                ['name' => $article['name'], 'familly_id' => $familyId],
                ['price' => $article['price'], 'familly_id' => $familyId],
            );
        }
    }
}
