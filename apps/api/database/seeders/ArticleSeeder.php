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
            // ['name' => 'CHAWARMA POUR 1000F', 'price' => 1000, 'family' => 'chawarma'],
            // ['name' => 'CHAWARMA (VIANDE & JAMBON)', 'price' => 1500, 'family' => 'chawarma'],
            // ['name' => 'HAMBURGER', 'price' => 1000, 'family' => 'hamburger'],
            // ['name' => 'DOUBLE HAMBURGER', 'price' => 1500, 'family' => 'hamburger'],
            // ['name' => 'CHEESBURGER', 'price' => 1200, 'family' => 'hamburger'],
            // ['name' => 'DOUBLE CHEESBURGER', 'price' => 2000, 'family' => 'hamburger'],
            // ['name' => 'PIC DAGOU', 'price' => 6000, 'family' => 'pizza'],
            // ['name' => 'FERMIERE', 'price' => 4500, 'family' => 'pizza'],
            // ['name' => 'GOLDEN AFRICA', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'DESIR', 'price' => 3400, 'family' => 'pizza'],
            // ['name' => 'CHIKEN', 'price' => 3000, 'family' => 'pizza'],
            // ['name' => 'PARADIS PECHEUR', 'price' => 5000, 'family' => 'pizza'],
            // ['name' => 'PARADIS', 'price' => 5000, 'family' => 'pizza'],
            // ['name' => 'PAYSANNE', 'price' => 5000, 'family' => 'pizza'],
            // ['name' => '4 FROMAGES', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'SAHELIENNE', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'LEA', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'MEXICAINE', 'price' => 4500, 'family' => 'pizza'],
            // ['name' => 'CAZANOVA', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'ESPAGNOLE', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'FRUITS DE MER', 'price' => 4000, 'family' => 'pizza'],
            // ['name' => 'ROYALE', 'price' => 3900, 'family' => 'pizza'],
            // ['name' => 'BENJA', 'price' => 3800, 'family' => 'pizza'],
            // ['name' => '3 FROMAGES', 'price' => 3700, 'family' => 'pizza'],
            // ['name' => 'ORIENTALE', 'price' => 3700, 'family' => 'pizza'],
            // ['name' => 'AMIGO', 'price' => 3500, 'family' => 'pizza'],
            // ['name' => 'PROVENCALE', 'price' => 3500, 'family' => 'pizza'],
            // ['name' => 'TROPICALE', 'price' => 3500, 'family' => 'pizza'],
            // ['name' => 'BOLOGNAISE (SICILIENNE)', 'price' => 3500, 'family' => 'pizza'],
            // ['name' => 'RICHARD', 'price' => 3500, 'family' => 'pizza'],
            // ['name' => 'PRINCESSE', 'price' => 3500, 'family' => 'pizza'],
            // ['name' => 'AMORE', 'price' => 3400, 'family' => 'pizza'],
            // ['name' => 'REINE', 'price' => 3400, 'family' => 'pizza'],
            // ['name' => 'OCEANE', 'price' => 3400, 'family' => 'pizza'],
            // ['name' => 'THONON', 'price' => 3400, 'family' => 'pizza'],
            // ['name' => 'HAWAIENNE (FRUITEE)', 'price' => 3400, 'family' => 'pizza'],
            // ['name' => 'MASSANE', 'price' => 3200, 'family' => 'pizza'],
            // ['name' => 'VEGETARIENNE (4 SEASONS)', 'price' => 3200, 'family' => 'pizza'],
            // ['name' => 'PAZINI', 'price' => 3000, 'family' => 'pizza'],
            // ['name' => 'ALEDJO', 'price' => 3000, 'family' => 'pizza'],
            // ['name' => 'PRINCE', 'price' => 3000, 'family' => 'pizza'],
            // ['name' => 'AMERICAINE', 'price' => 2800, 'family' => 'pizza'],
            // ['name' => 'CABANA', 'price' => 2800, 'family' => 'pizza'],
            // ['name' => 'FORESTIERE', 'price' => 2700, 'family' => 'pizza'],
            // ['name' => 'LINGO', 'price' => 2500, 'family' => 'pizza'],
            // ['name' => 'ALBASSA', 'price' => 2500, 'family' => 'pizza'],
            // ['name' => 'MARGUERITA POUR 2000', 'price' => 2000, 'family' => 'pizza'],
            // ['name' => 'MARGUERITA POUR 3000', 'price' => 3000, 'family' => 'pizza'],

            // Cannette BB
            // ['name' => 'COCA COLA CANETTE', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'SPRITE CANETTE', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'FANTA CANETTE', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'COCKTAIL CANETTE', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'MALTA CANETTE', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'SPORT ACTIF CANETTE', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'PILS BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            // ['name' => 'FLAG BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            // ['name' => 'LAGER BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            // ['name' => 'EKU BOUTEILLE', 'price' => 800, 'family' => 'bouteille bb'],
            // ['name' => 'AWOUYO BOUTEILLE', 'price' => 700, 'family' => 'bouteille bb'],
            // ['name' => 'BEAU FORT BOUTEILLE', 'price' => 650, 'family' => 'bouteille bb'],
            // ['name' => 'DOPPEL BOUTEILLE', 'price' => 650, 'family' => 'bouteille bb'],
            // ['name' => 'CASTEL BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            // ['name' => 'GUINESS BOUTEILLE', 'price' => 700, 'family' => 'bouteille bb'],
            // ['name' => 'XXL BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            // ['name' => 'TONIC BOUTEILLE', 'price' => 400, 'family' => 'bouteille bb'],
            // ['name' => 'COCA COLA BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            // ['name' => 'AGRUME BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            // ['name' => 'COCKTAIL BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            // ['name' => 'POM POM BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            // ['name' => 'RACINE BOUTEILLE', 'price' => 500, 'family' => 'bouteille bb'],
            // ['name' => 'CHILL BOUTEILLE', 'price' => 600, 'family' => 'bouteille bb'],
            // ['name' => 'K.O', 'price' => 1000, 'family' => 'canette bb'],
            // ['name' => 'GRAND SPORTIF GM', 'price' => 800, 'family' => 'canette bb'],
            // ['name' => 'VANPUR', 'price' => 600, 'family' => 'canette bb'],
            // ['name' => 'VANPUR MALT', 'price' => 700, 'family' => 'canette bb'],
            // ['name' => 'PANACHE POUR 500', 'price' => 500, 'family' => 'canette bb'],
            // ['name' => 'BIERE IMPPRTEE', 'price' => 500, 'family' => 'canette bb'],
            // ['name' => 'BECKERS', 'price' => 400, 'family' => 'canette bb'],
            // ['name' => 'GRAND SPORTIF PM', 'price' => 600, 'family' => 'canette bb'],

            // Jus
            // ['name' => 'FRUITTELLI', 'price' => 1000, 'family' => 'jus'],
            // ['name' => 'LAIT HOLOUDIA', 'price' => 1200, 'family' => 'jus'],
            // ['name' => 'ORIGIN GM', 'price' => 1000, 'family' => 'jus'],
            // ['name' => 'ORIGIN PM', 'price' => 600, 'family' => 'jus'],
            // ['name' => 'SMINORF', 'price' => 700, 'family' => 'jus'],
            // ['name' => 'FIRSTY PM', 'price' => 500, 'family' => 'jus'],
            // ['name' => 'FIRSTY GM', 'price' => 800, 'family' => 'jus'],
            // ['name' => 'VIDALE GM', 'price' => 500, 'family' => 'jus'],
            // ['name' => 'VIDALE PM', 'price' => 200, 'family' => 'jus'],
            // ['name' => 'PANACHE POUR 250', 'price' => 250, 'family' => 'jus'],
            // ['name' => 'DESPERADO', 'price' => 1000, 'family' => 'jus'],
            // ['name' => 'RED BULL', 'price' => 800, 'family' => 'jus'],
            // ['name' => 'YEP JUS', 'price' => 600, 'family' => 'jus'],
            // ['name' => 'EXCELLENCE', 'price' => 1300, 'family' => 'jus'],

            // Bouteille SNB
            // ['name' => 'DJAMA PILS', 'price' => 500, 'family' => 'bouteille snb'],
            // ['name' => 'DJAMA LAGER', 'price' => 500, 'family' => 'bouteille snb'],

            // Cannette SNB
            // ['name' => 'CHAP COCKTAIL', 'price' => 500, 'family' => 'canette snb'],
            // ['name' => 'CHAP LIMONADE', 'price' => 300, 'family' => 'canette snb'],
            // ['name' => 'CHAP COCA', 'price' => 500, 'family' => 'canette snb'],
            // ['name' => 'DJAMA PANACHE', 'price' => 500, 'family' => 'canette snb'],

            // Sucreries cannette
            ['name' => 'Coca', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Sprite', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Fanta Orange', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Malta', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Coktail', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Malta Guinness', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Ira', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Schweppes', 'price' => 500, 'family' => 'sucreries cannette'],
            ['name' => 'Chap', 'price' => 500, 'family' => 'sucreries cannette'],

            // Sucreries cannette (VIP & ROOFTOP)
            ['name' => 'Coca - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Sprite - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Fanta Orange - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Malta - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Coktail - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Malta Guinness - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Ira - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Schweppes - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],
            ['name' => 'Chap - VIP', 'price' => 1000, 'family' => 'sucreries cannette'],

            // Bierre cannette
            ['name' => 'Pils', 'price' => 700, 'family' => 'bierre cannette'],
            ['name' => 'Beaufort', 'price' => 700, 'family' => 'bierre cannette'],
            ['name' => 'Castel', 'price' => 700, 'family' => 'bierre cannette'],
            ['name' => 'Djama Pilsner', 'price' => 700, 'family' => 'bierre cannette'],
            ['name' => 'Djama Lager', 'price' => 700, 'family' => 'bierre cannette'],
            ['name' => 'Beckers', 'price' => 700, 'family' => 'bierre cannette'],
            ['name' => 'Guinness', 'price' => 1000, 'family' => 'bierre cannette'],

            // Bierre cannette (VIP & ROOFTOP)
            ['name' => 'Pils', 'price' => 1000, 'family' => 'bierre cannette'],
            ['name' => 'Beaufort', 'price' => 1000, 'family' => 'bierre cannette'],
            ['name' => 'Castel', 'price' => 1000, 'family' => 'bierre cannette'],
            ['name' => 'Djama Pilsner', 'price' => 1000, 'family' => 'bierre cannette'],
            ['name' => 'Djama Lager', 'price' => 1000, 'family' => 'bierre cannette'],
            ['name' => 'Beckers', 'price' => 1000, 'family' => 'bierre cannette'],
            ['name' => 'Guinness', 'price' => 1500, 'family' => 'bierre cannette'],

            // Sucreries bouteille
            ['name' => 'Coca', 'price' => 500, 'family' => 'sucreries bouteille'],
            ['name' => 'Sprite', 'price' => 500, 'family' => 'sucreries bouteille'],
            ['name' => 'Coktail', 'price' => 500, 'family' => 'sucreries bouteille'],
            ['name' => 'Chap Cola', 'price' => 500, 'family' => 'sucreries bouteille'],
            ['name' => 'Chap Coktail', 'price' => 500, 'family' => 'sucreries bouteille'],
            ['name' => 'XXL', 'price' => 1000, 'family' => 'sucreries bouteille'],

            // Sucreries bouteille (VIP & ROOFTOP)
            ['name' => 'Coca', 'price' => 1000, 'family' => 'sucreries bouteille'],
            ['name' => 'Sprite', 'price' => 1000, 'family' => 'sucreries bouteille'],
            ['name' => 'Coktail', 'price' => 1000, 'family' => 'sucreries bouteille'],
            ['name' => 'Chap Cola', 'price' => 1000, 'family' => 'sucreries bouteille'],
            ['name' => 'Chap Coktail', 'price' => 1000, 'family' => 'sucreries bouteille'],
            ['name' => 'XXL', 'price' => 1000, 'family' => 'sucreries bouteille'],

            // Bierre bouteille


            // Plats chaud
            ['name' => 'Salade Togolaise', 'price' => 3000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, carotte, concombre, poivron, oignon, viande, thon, sardine et œuf.'],
            ['name' => 'Salade Niçoise', 'price' => 3000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, thon, poivron, oignon, œuf dur et olives noires.'],
            ['name' => 'Salade du Chef', 'price' => 2500, 'family' => 'salades', 'description' => 'Laitue, tomate, concombre, poivron, oignon, œuf et carotte râpée.'],
            ['name' => 'Soupe de poisson', 'price' => 5000, 'family' => 'potages'],
            ['name' => 'Soupe de poulet aux herbes aromatiques', 'price' => 5000, 'family' => 'potages'],
            ['name' => 'Soupe de carotte au gingembre', 'price' => 4000, 'family' => 'potages'],
            ['name' => 'Spaghetti Riche', 'price' => 2500, 'family' => 'pâtes alimentaires', 'description' => 'Viande de bœuf, saucisse, omelette et légumes.'],
            ['name' => 'Spaghetti aux Légumes (Végétarien)', 'price' => 2500, 'family' => 'pâtes alimentaires'],
            ['name' => 'Spaghetti Bolognaise', 'price' => 3500, 'family' => 'pâtes alimentaires'],
            ['name' => 'Penne Pesto', 'price' => 3500, 'family' => 'pâtes alimentaires', 'description' => 'Au choix : viande de bœuf ou poulet.'],
            ['name' => 'Spaghetti à la Crème Fraîche & Viande', 'price' => 4000, 'family' => 'pâtes alimentaires'],
            ['name' => 'Poisson braisé', 'price' => 10000, 'family' => 'grillades'],
            ['name' => 'Poulet braisé (1/4)', 'price' => 5000, 'family' => 'grillades'],
            ['name' => 'Brochette de bœuf aux légumes', 'price' => 5000, 'family' => 'grillades'],
            ['name' => 'Sauté de bœuf aux légumes', 'price' => 5000, 'family' => 'grillades'],
            ['name' => 'Akoumé sauce adémé', 'price' => 5000, 'family' => 'plats locaux'],
            ['name' => 'Sauce gboma goussi', 'price' => 5000, 'family' => 'plats locaux'],
            ['name' => 'Fufu / sauce claire', 'price' => 5000, 'family' => 'plats locaux', 'description' => 'Au poulet bicyclette ou poisson fumé.'],
            ['name' => "Fufu / sauce d'arachide au poulet", 'price' => 5000, 'family' => 'plats locaux'],
            ['name' => 'Moyo (yébessessi) au poisson', 'price' => 5000, 'family' => 'plats locaux', 'description' => "Accompagné d'Akoumé ou d'Akpan."],
            ['name' => 'Frites Gigottin', 'price' => 3500, 'family' => 'assiette gourmande', 'description' => 'Chips au fromage, frites et ailerons. Servi chaud et croustillant à partager.'],
            ['name' => 'Ananas en pirogue & salade de fruits', 'price' => 2000, 'family' => 'desserts', 'description' => 'Fruits tropicaux frais préparés minute.'],
            
            // Plats chaud - VIP
            ['name' => 'Salade Togolaise - VIP', 'price' => 4000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, carotte, concombre, poivron, oignon, viande, thon, sardine et œuf.'],
            ['name' => 'Salade Niçoise - VIP', 'price' => 4000, 'family' => 'salades', 'description' => 'Pomme de terre, tomate, laitue, thon, poivron, oignon, œuf dur et olives noires.'],
            ['name' => 'Salade du Chef - VIP', 'price' => 3500, 'family' => 'salades', 'description' => 'Laitue, tomate, concombre, poivron, oignon, œuf et carotte râpée.'],
            ['name' => 'Soupe de poisson - VIP', 'price' => 6000, 'family' => 'potages'],
            ['name' => 'Soupe de poulet aux herbes aromatiques - VIP', 'price' => 6000, 'family' => 'potages'],
            ['name' => 'Soupe de carotte au gingembre - VIP', 'price' => 5000, 'family' => 'potages'],
            ['name' => 'Spaghetti Riche - VIP', 'price' => 3500, 'family' => 'pâtes alimentaires', 'description' => 'Viande de bœuf, saucisse, omelette et légumes.'],
            ['name' => 'Spaghetti aux Légumes (Végétarien) - VIP', 'price' => 3500, 'family' => 'pâtes alimentaires'],
            ['name' => 'Spaghetti Bolognaise - VIP', 'price' => 4500, 'family' => 'pâtes alimentaires'],
            ['name' => 'Penne Pesto - VIP', 'price' => 4500, 'family' => 'pâtes alimentaires', 'description' => 'Au choix : viande de bœuf ou poulet.'],
            ['name' => 'Spaghetti à la Crème Fraîche & Viande - VIP', 'price' => 5000, 'family' => 'pâtes alimentaires'],
            ['name' => 'Poisson braisé - VIP', 'price' => 11000, 'family' => 'grillades'],
            ['name' => 'Poulet braisé (1/4) - VIP', 'price' => 6000, 'family' => 'grillades'],
            ['name' => 'Brochette de bœuf aux légumes - VIP', 'price' => 6000, 'family' => 'grillades'],
            ['name' => 'Sauté de bœuf aux légumes - VIP', 'price' => 6000, 'family' => 'grillades'],
            ['name' => 'Akoumé sauce adémé - VIP', 'price' => 6000, 'family' => 'plats locaux'],
            ['name' => 'Sauce gboma goussi - VIP', 'price' => 6000, 'family' => 'plats locaux'],
            ['name' => 'Fufu / sauce claire - VIP', 'price' => 6000, 'family' => 'plats locaux', 'description' => 'Au poulet bicyclette ou poisson fumé.'],
            ['name' => "Fufu / sauce d'arachide au poulet - VIP", 'price' => 6000, 'family' => 'plats locaux'],
            ['name' => 'Moyo (yébessessi) au poisson - VIP', 'price' => 6000, 'family' => 'plats locaux', 'description' => "Accompagné d'Akoumé ou d'Akpan."],
            ['name' => 'Frites Gigottin - VIP', 'price' => 4500, 'family' => 'assiette gourmande', 'description' => 'Chips au fromage, frites et ailerons. Servi chaud et croustillant à partager.'],
            ['name' => 'Ananas en pirogue & salade de fruits - VIP', 'price' => 3000, 'family' => 'desserts', 'description' => 'Fruits tropicaux frais préparés minute.'],

            ['name' => 'ACCOMPAGNEMENT', 'price' => 0, 'family' => 'accompagnement', 'description' => 'Garniture au choix : riz blanc, riz gras, pommes sautées aux légumes, spaghetti, attiéké ou aloko.'],
        ];

        foreach ($articles as $article) {
            $familyId = $families[$article['family']] ?? null;
            if ($familyId === null) {
                continue;
            }
            Article::query()->updateOrCreate(
                ['name' => $article['name'], 'familly_id' => $familyId],
                array_filter([
                    'price'       => $article['price'],
                    'familly_id'  => $familyId,
                    'description' => $article['description'] ?? null,
                ], static fn (mixed $value): bool => $value !== null),
            );
        }
    }
}
