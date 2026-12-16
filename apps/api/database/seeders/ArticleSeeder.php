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
        $articles = [];

        $addArticle = static function (
            string $name,
            int $price,
            string $family,
            ?string $description = null,
            ?string $legacyName = null,
        ) use (&$articles): void {
            $article = ['name' => $name, 'price' => $price, 'family' => $family];

            if ($description !== null) {
                $article['description'] = $description;
            }

            if ($legacyName !== null) {
                $article['legacy_name'] = $legacyName;
            }

            $articles[] = $article;
        };

        $addAreaPrices = static function (array $item) use ($addArticle): void {
            $addArticle(
                $item['name'],
                $item['hall'],
                $item['family'],
                $item['description'] ?? null,
                $item['legacy_hall_name'] ?? null,
            );
            $addArticle(
                $item['name'] . ' - VIP',
                $item['vip'],
                $item['family'],
                $item['description'] ?? null,
                $item['legacy_vip_name'] ?? ($item['name'] . ' - VIP Rooftop'),
            );
        };

        $areaPricedArticles = [
            // Pizzas: prix Hall de la carte illustrée, prix VIP du menu Rooftop.
            ['name' => 'LEA', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => 'Crème fraîche, tomate fraîche, oignons, fromage, poivron, jambon, œuf et olives.'],
            ['name' => 'SAHELIENNE', 'family' => 'pizza', 'hall' => 5500, 'vip' => 6500, 'description' => 'Crème fraîche, bœuf épicé, oignon blanc, poivron, fromage et olives.'],
            ['name' => '4 FROMAGES', 'family' => 'pizza', 'hall' => 6000, 'vip' => 7000, 'description' => "Tomate, mozzarella, emmental, bleu d'Auvergne, chèvre frais et ail."],
            ['name' => 'PAYSANNE', 'family' => 'pizza', 'hall' => 6000, 'vip' => 7000, 'description' => 'Crème fraîche, fromage, champignons, lardons poêlés, oignons blancs, œuf et olives.'],
            ['name' => 'PARADIS', 'family' => 'pizza', 'hall' => 6000, 'vip' => 7000, 'description' => 'Sauce tomate, champignons, oignons blancs et verts, poivrons, ail, jambon, merguez, chorizo, fromage, œuf et olives.'],
            ['name' => 'PARADIS PECHEUR', 'family' => 'pizza', 'hall' => 6000, 'vip' => 7000, 'description' => 'Sauce tomate, champignons, oignons blancs et verts, crevettes, calamars persillés, poivrons verts, ail, fromage et olives.'],
            ['name' => 'CHICKEN', 'family' => 'pizza', 'hall' => 4000, 'vip' => 5000, 'description' => 'Sauce tomate, poulet, fromage et olives.', 'legacy_hall_name' => 'CHIKEN'],
            ['name' => 'DESIR', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, poulet, oignon vert, olives et poivrons.'],
            ['name' => 'GOLDEN AFRICA', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => 'Sauce tomate, fromage, poulet, olives et crème fraîche.'],
            ['name' => 'FERMIERE', 'family' => 'pizza', 'hall' => 5500, 'vip' => 6500, 'description' => 'Sauce tomate, champignons, blanc de poulet, chèvre, ail, poivron vert, fromage et olives.'],
            ['name' => 'PIC DAGOU', 'family' => 'pizza', 'hall' => 7000, 'vip' => 8000, 'description' => 'Sauce tomate, viande, blanc de poulet, jambon, saucisse, fromages, crème fraîche et olives.'],

            // Pizzas de la carte Hall et leurs tarifs Rooftop indiqués dans le PDF.
            ['name' => 'MARGUERITA', 'family' => 'pizza', 'hall' => 3500, 'vip' => 4500, 'description' => 'Sauce tomate, fromage et olives.'],
            ['name' => 'CABANA', 'family' => 'pizza', 'hall' => 3700, 'vip' => 4700, 'description' => 'Sauce tomate, saucisse, fromage et olives.'],
            ['name' => 'FORESTIERE', 'family' => 'pizza', 'hall' => 3800, 'vip' => 4800, 'description' => 'Sauce tomate, fromage, champignons et olives.'],
            ['name' => 'AMERICAINE', 'family' => 'pizza', 'hall' => 3800, 'vip' => 4800, 'description' => 'Sauce tomate, fromage, jambon et olives.'],
            ['name' => 'PEPERONI', 'family' => 'pizza', 'hall' => 4000, 'vip' => 5000, 'description' => 'Sauce tomate, fromage, chorizo et olives.'],
            ['name' => 'PRINCE', 'family' => 'pizza', 'hall' => 4000, 'vip' => 5000, 'description' => 'Crème fraîche, jambon, fromage et olives.'],
            ['name' => 'ALEDJO', 'family' => 'pizza', 'hall' => 4000, 'vip' => 5000, 'description' => 'Crème fraîche, oignons, poivron, tomate, fromage et olives.'],
            ['name' => 'PAZINI', 'family' => 'pizza', 'hall' => 4000, 'vip' => 5000, 'description' => 'Sauce tomate, oignon, poivron, tomate fraîche, fromage et olives.'],
            ['name' => 'VEGETARIENNE (4 SEASONS)', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, champignons, oignons blancs et verts, poivron vert, ail et olives.'],
            ['name' => 'MASSANE', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, viande de bœuf, jambon, fromage et olives.'],
            ['name' => 'HAWAIENNE (FRUITEE)', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, champignons, ananas, crème, oignon vert et olives.'],
            ['name' => 'THONON', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, oignon, thon et olives.'],
            ['name' => 'OCEANE', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, champignons, thon, oignon vert et olives.'],
            ['name' => 'REINE', 'family' => 'pizza', 'hall' => 4400, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, champignons, jambon et olives.'],
            ['name' => 'PRINCESSE', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, jambon, oignon blanc, poivron, fromage et olives.'],
            ['name' => 'RICHARD', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, champignons, oignon, œuf, piment vert, poivron, ail, fromage et olives.'],
            ['name' => 'BOLOGNAISE (SICILIENNE)', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, bœuf épicé, oignon blanc, poivron et olives.'],
            ['name' => 'TROPICALE', 'family' => 'pizza', 'hall' => 4500, 'vip' => 5500, 'description' => 'Sauce tomate, fromage, champignons, jambon, ananas, oignon vert et olives.'],
            ['name' => 'ORIENTALE', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => 'Sauce tomate, champignons, oignon blanc, merguez, poivron vert, fromage et olives.'],
            ['name' => '3 FROMAGES', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => "Sauce tomate, mozzarella, emmental, bleu d'Auvergne, ail et olives."],
            ['name' => 'BENJA', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => 'Sauce tomate, fromage, champignons, thon, oignon vert, olives et merguez.'],
            ['name' => 'ROYALE', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => 'Sauce tomate, fromage, champignons, jambon, crème fraîche, œuf et olives.'],
            ['name' => 'FRUITS DE MER', 'family' => 'pizza', 'hall' => 5000, 'vip' => 6000, 'description' => 'Sauce tomate, fromage, crevettes, calamars persillés, ail et olives.'],
            ['name' => 'ESPAGNOLE', 'family' => 'pizza', 'hall' => 5500, 'vip' => 6500, 'description' => 'Sauce tomate, fromage, champignons, jambon, chorizo et olives.'],
            ['name' => 'CAZANOVA', 'family' => 'pizza', 'hall' => 5500, 'vip' => 6500, 'description' => 'Sauce tomate, fromage, champignons, jambon, merguez et olives.'],
            ['name' => 'MEXICAINE', 'family' => 'pizza', 'hall' => 5500, 'vip' => 6500, 'description' => 'Sauce tomate, fromage, haricots rouges, maïs, bœuf épicé, oignon blanc, poivron vert et olives.'],

            // Tarifs Hall et VIP des chawarmas, burgers et portions.
            ['name' => 'Chawarma viande', 'family' => 'chawarma', 'hall' => 1500, 'vip' => 2500, 'legacy_hall_name' => 'CHAWARMA POUR 1000F'],
            ['name' => 'Chawarma poulet', 'family' => 'chawarma', 'hall' => 2200, 'vip' => 3000],
            ['name' => 'Chawarma végétarien', 'family' => 'chawarma', 'hall' => 2000, 'vip' => 3000],
            ['name' => 'Chawarma fromage', 'family' => 'chawarma', 'hall' => 2000, 'vip' => 3000],
            ['name' => 'Chawarma viande & jambon', 'family' => 'chawarma', 'hall' => 2200, 'vip' => 3200, 'legacy_hall_name' => 'CHAWARMA (VIANDE & JAMBON)'],
            ['name' => 'Burger', 'family' => 'hamburger', 'hall' => 1500, 'vip' => 2500, 'legacy_hall_name' => 'HAMBURGER'],
            ['name' => 'Cheese burger', 'family' => 'hamburger', 'hall' => 2000, 'vip' => 3000, 'legacy_hall_name' => 'CHEESBURGER'],
            ['name' => 'Double burger', 'family' => 'hamburger', 'hall' => 2200, 'vip' => 3200, 'legacy_hall_name' => 'DOUBLE HAMBURGER'],
            ['name' => 'Double cheese burger', 'family' => 'hamburger', 'hall' => 3000, 'vip' => 4000, 'legacy_hall_name' => 'DOUBLE CHEESBURGER'],
            ['name' => 'Portion de viande', 'family' => 'portions', 'hall' => 1000, 'vip' => 2000],
            ['name' => 'Portion de frites', 'family' => 'portions', 'hall' => 1000, 'vip' => 2000],

            // Boissons vendues aux deux tarifs indiqués sur la carte.
            ['name' => 'Coca', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Coca - VIP'],
            ['name' => 'Sprite', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Sprite - VIP'],
            ['name' => 'Fanta Orange', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Fanta Orange - VIP'],
            ['name' => 'Malta', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Malta - VIP'],
            ['name' => 'Cocktail', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_hall_name' => 'Coktail', 'legacy_vip_name' => 'Coktail - VIP'],
            ['name' => 'Malta Guinness', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Malta Guinness - VIP'],
            ['name' => 'Ira', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Ira - VIP'],
            ['name' => 'Schweppes', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Schweppes - VIP'],
            ['name' => 'Chap', 'family' => 'sodas en canette', 'hall' => 500, 'vip' => 1000, 'legacy_vip_name' => 'Chap - VIP'],
            ['name' => 'Pils', 'family' => 'bières en canette', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Beaufort', 'family' => 'bières en canette', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Castel', 'family' => 'bières en canette', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Djama Pilsner', 'family' => 'bières en canette', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Djama Lager', 'family' => 'bières en canette', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Beckers', 'family' => 'bières en canette', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Guinness', 'family' => 'bières en canette', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Coca', 'family' => 'sodas en bouteille', 'hall' => 500, 'vip' => 1000],
            ['name' => 'Sprite', 'family' => 'sodas en bouteille', 'hall' => 500, 'vip' => 1000],
            ['name' => 'Cocktail', 'family' => 'sodas en bouteille', 'hall' => 500, 'vip' => 1000, 'legacy_hall_name' => 'Coktail'],
            ['name' => 'Chao Cola', 'family' => 'sodas en bouteille', 'hall' => 500, 'vip' => 1000, 'legacy_hall_name' => 'Chap Cola'],
            ['name' => 'Chap Cocktail', 'family' => 'sodas en bouteille', 'hall' => 500, 'vip' => 1000, 'legacy_hall_name' => 'Chap Coktail'],
            ['name' => 'XXL', 'family' => 'sodas en bouteille', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Pils', 'family' => 'bières en bouteille', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Beaufort', 'family' => 'bières en bouteille', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Castel', 'family' => 'bières en bouteille', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Djama Pilsner', 'family' => 'bières en bouteille', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Djama Lager', 'family' => 'bières en bouteille', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Beckers', 'family' => 'bières en bouteille', 'hall' => 700, 'vip' => 1000],
            ['name' => 'Guinness', 'family' => 'bières en bouteille', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Awooyo', 'family' => 'bières en bouteille', 'hall' => 1500, 'vip' => 2000, 'legacy_hall_name' => 'AWOUYO BOUTEILLE'],
            ['name' => 'Petit modèle', 'family' => 'eaux minérales', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Grand modèle / gazeuse', 'family' => 'eaux minérales', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Ananas', 'family' => 'jus naturels', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Orange', 'family' => 'jus naturels', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Mangue', 'family' => 'jus naturels', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Pastèque', 'family' => 'jus naturels', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Corossol', 'family' => 'jus naturels', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Alangba', 'family' => 'jus naturels', 'hall' => 500, 'vip' => 1000],
            ['name' => 'Gingembre', 'family' => 'jus naturels', 'hall' => 1000, 'vip' => 1500],
            ['name' => 'Heineken', 'family' => 'boissons importées', 'hall' => 1500, 'vip' => 2000],
            ['name' => 'Red Bull', 'family' => 'boissons importées', 'hall' => 1500, 'vip' => 2000],
            ['name' => 'Desperados', 'family' => 'boissons importées', 'hall' => 1500, 'vip' => 2000],
            ['name' => 'Smirnoff', 'family' => 'boissons importées', 'hall' => 1500, 'vip' => 2000],
            ['name' => 'Jus 1 Litre', 'family' => 'boissons importées', 'hall' => 1500, 'vip' => 2000],
            ['name' => 'Hollandia', 'family' => 'boissons importées', 'hall' => 1500, 'vip' => 2000],
            ['name' => 'Vita Milk', 'family' => 'boissons importées', 'hall' => 800, 'vip' => 1000],
            ['name' => 'Vin de Palme', 'family' => 'boissons importées', 'hall' => 600, 'vip' => 1000],
            ['name' => 'Jus extra', 'family' => 'boissons importées', 'hall' => 800, 'vip' => 1000],
            ['name' => 'Vin Rouge', 'family' => 'vins', 'hall' => 7000, 'vip' => 8000],
            ['name' => 'Vin Blanc', 'family' => 'vins', 'hall' => 7000, 'vip' => 8000],
            ['name' => 'Vin Rosé', 'family' => 'vins', 'hall' => 5000, 'vip' => 6000],
            ['name' => 'Vin Mousseux', 'family' => 'vins', 'hall' => 7000, 'vip' => 8000],

            // Plats de la carte Chez Léa précédente, conservés et mis à jour.
            ['name' => 'Salade Togolaise', 'family' => 'salades', 'hall' => 3000, 'vip' => 4000, 'description' => 'Pomme de terre, tomate, laitue, carotte, concombre, poivron, oignon, viande, thon, sardine et œuf.', 'legacy_vip_name' => 'Salade Togolaise - VIP'],
            ['name' => 'Salade Niçoise', 'family' => 'salades', 'hall' => 3000, 'vip' => 4000, 'description' => 'Pomme de terre, tomate, laitue, thon, poivron, oignon, œuf dur et olives noires.', 'legacy_vip_name' => 'Salade Niçoise - VIP'],
            ['name' => 'Salade du Chef', 'family' => 'salades', 'hall' => 2500, 'vip' => 3500, 'description' => 'Laitue, tomate, concombre, poivron, oignon, œuf et carotte râpée.', 'legacy_vip_name' => 'Salade du Chef - VIP'],
            ['name' => 'Soupe de poisson', 'family' => 'potages', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Soupe de poisson - VIP'],
            ['name' => 'Soupe de poulet aux herbes aromatiques', 'family' => 'potages', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Soupe de poulet aux herbes aromatiques - VIP'],
            ['name' => 'Soupe de carotte au gingembre', 'family' => 'potages', 'hall' => 4000, 'vip' => 5000, 'legacy_vip_name' => 'Soupe de carotte au gingembre - VIP'],
            ['name' => 'Spaghetti Riche', 'family' => 'pâtes alimentaires', 'hall' => 2500, 'vip' => 3500, 'description' => 'Viande de bœuf, saucisse, omelette et légumes.', 'legacy_vip_name' => 'Spaghetti Riche - VIP'],
            ['name' => 'Spaghetti aux Légumes (Végétarien)', 'family' => 'pâtes alimentaires', 'hall' => 2500, 'vip' => 3500, 'legacy_vip_name' => 'Spaghetti aux Légumes (Végétarien) - VIP'],
            ['name' => 'Spaghetti Bolognaise', 'family' => 'pâtes alimentaires', 'hall' => 3500, 'vip' => 4500, 'legacy_vip_name' => 'Spaghetti Bolognaise - VIP'],
            ['name' => 'Penne Pesto', 'family' => 'pâtes alimentaires', 'hall' => 3500, 'vip' => 4500, 'description' => 'Au choix : viande de bœuf ou poulet.', 'legacy_vip_name' => 'Penne Pesto - VIP'],
            ['name' => 'Spaghetti à la Crème Fraîche & Viande', 'family' => 'pâtes alimentaires', 'hall' => 4000, 'vip' => 5000, 'legacy_vip_name' => 'Spaghetti à la Crème Fraîche & Viande - VIP'],
            ['name' => 'Poisson braisé', 'family' => 'grillades', 'hall' => 10000, 'vip' => 11000, 'legacy_vip_name' => 'Poisson braisé - VIP'],
            ['name' => 'Poulet braisé (1/4)', 'family' => 'grillades', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Poulet braisé (1/4) - VIP'],
            ['name' => 'Brochette de bœuf aux légumes', 'family' => 'grillades', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Brochette de bœuf aux légumes - VIP'],
            ['name' => 'Sauté de bœuf aux légumes', 'family' => 'grillades', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Sauté de bœuf aux légumes - VIP'],
            ['name' => 'Akoumé sauce adémé', 'family' => 'plats locaux', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Akoumé sauce adémé - VIP'],
            ['name' => 'Sauce gboma goussi', 'family' => 'plats locaux', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => 'Sauce gboma goussi - VIP'],
            ['name' => 'Fufu / sauce claire', 'family' => 'plats locaux', 'hall' => 5000, 'vip' => 6000, 'description' => 'Au poulet bicyclette ou poisson fumé.', 'legacy_vip_name' => 'Fufu / sauce claire - VIP'],
            ['name' => "Fufu / sauce d'arachide au poulet", 'family' => 'plats locaux', 'hall' => 5000, 'vip' => 6000, 'legacy_vip_name' => "Fufu / sauce d'arachide au poulet - VIP"],
            ['name' => 'Moyo (yébessessi) au poisson', 'family' => 'plats locaux', 'hall' => 5000, 'vip' => 6000, 'description' => "Accompagné d'Akoumé ou d'Akpan.", 'legacy_vip_name' => 'Moyo (yébessessi) au poisson - VIP'],
            ['name' => 'Frites Gigottin', 'family' => 'assiette gourmande', 'hall' => 3500, 'vip' => 4500, 'description' => 'Chips au fromage, frites et ailerons. Servi chaud et croustillant à partager.', 'legacy_vip_name' => 'Frites Gigottin - VIP'],
            ['name' => 'Ananas en pirogue & salade de fruits', 'family' => 'desserts', 'hall' => 2000, 'vip' => 3000, 'description' => 'Fruits tropicaux frais préparés minute.', 'legacy_vip_name' => 'Ananas en pirogue & salade de fruits - VIP'],

            // Petit-déjeuner et pause matinale.
            ['name' => 'Thé', 'family' => 'boissons chaudes', 'hall' => 500],
            ['name' => 'Café Noir', 'family' => 'boissons chaudes', 'hall' => 500],
            ['name' => 'Café au Lait', 'family' => 'boissons chaudes', 'hall' => 1000],
            ['name' => 'Espresso', 'family' => 'boissons chaudes', 'hall' => 1500],
            ['name' => 'Chocolat Chaud', 'family' => 'boissons chaudes', 'hall' => 1000],
            ['name' => 'Petit-déjeuner composé', 'family' => 'petit-déjeuner', 'hall' => 2500, 'description' => 'Boisson chaude, omelette nature, crudités, pain et jus naturel.'],
            ['name' => 'Omelette nature + pain', 'family' => 'petit-déjeuner', 'hall' => 500],
            ['name' => 'Omelette aux légumes + jambon + fromage + pain', 'family' => 'petit-déjeuner', 'hall' => 1500],
            ['name' => 'Sandwich', 'family' => 'gourmandises', 'hall' => 1000],
            ['name' => 'Gaufres nature', 'family' => 'gourmandises', 'hall' => 1500],
            ['name' => 'Crêpes nature', 'family' => 'gourmandises', 'hall' => 1500],
            ['name' => 'Gaufres au chocolat ou confiture', 'family' => 'gourmandises', 'hall' => 2500],
            ['name' => 'Crêpes au chocolat ou confiture', 'family' => 'gourmandises', 'hall' => 2500],

            // Liqueurs et cocktails de la carte Lounge & VIP Rooftop.
            ['name' => 'Aperol', 'family' => 'liqueurs', 'hall' => 4000],
            ['name' => 'Rhum Blanc', 'family' => 'liqueurs', 'hall' => 4000],
            ['name' => 'Rhum Brun', 'family' => 'liqueurs', 'hall' => 4000],
            ['name' => 'Martini Blanc', 'family' => 'liqueurs', 'hall' => 4000],
            ['name' => 'Martini Rouge', 'family' => 'liqueurs', 'hall' => 4000],
            ['name' => 'Pastis', 'family' => 'liqueurs', 'hall' => 4000],
            ['name' => 'Red Label', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Tequila', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Baileys', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => "Ballantine's", 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Glenmorangie', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => "Grant's", 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Campari', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => "Jack Daniel's", 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Jägermeister', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Jameson', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'J&B', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Malibu', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Vodka Absolut', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => "Graham's", 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Gin', 'family' => 'liqueurs', 'hall' => 4500],
            ['name' => 'Hennessy', 'family' => 'liqueurs', 'hall' => 5000],
            ['name' => 'Monkey Shoulder', 'family' => 'liqueurs', 'hall' => 5000],
            ['name' => 'Tomatin', 'family' => 'liqueurs', 'hall' => 5000],
            ['name' => 'Caol Ila', 'family' => 'liqueurs', 'hall' => 5000],
            ['name' => 'Carlos', 'family' => 'liqueurs', 'hall' => 5000],
            ['name' => 'Cointreau', 'family' => 'liqueurs', 'hall' => 5000],
            ['name' => 'Black Label', 'family' => 'liqueurs', 'hall' => 6000],
            ['name' => 'Chivas', 'family' => 'liqueurs', 'hall' => 6000],
            ['name' => 'Dimple', 'family' => 'liqueurs', 'hall' => 6000],
            ['name' => 'Glenfiddich', 'family' => 'liqueurs', 'hall' => 8000],
            ['name' => 'Mojito', 'family' => 'cocktails alcoolisés', 'hall' => 3000],
            ['name' => 'Tropical Menthe', 'family' => 'cocktails alcoolisés', 'hall' => 3000],
            ['name' => 'Bora Bora', 'family' => 'cocktails alcoolisés', 'hall' => 3000],
            ['name' => 'Tropical Menthe', 'family' => 'cocktails sans alcool', 'hall' => 2500],
            ['name' => 'Bora Bora', 'family' => 'cocktails sans alcool', 'hall' => 2500],
            ['name' => 'Perroquet', 'family' => 'cocktails sans alcool', 'hall' => 2500],

            ['name' => 'CAPRICCIOSA - VIP', 'family' => 'pizza', 'hall' => 9000, 'description' => 'Sauce tomate, fromage, viande, champignons, chorizo, œuf, crème fraîche et olives.'],
            ['name' => 'ACCOMPAGNEMENT', 'family' => 'accompagnement', 'hall' => 0, 'description' => 'Garniture au choix : riz blanc, riz gras, pommes sautées aux légumes, spaghetti, attiéké ou aloko.'],
            // Champagne is shown without prices on the menu, so it is not seeded yet.
        ];

        foreach ($areaPricedArticles as &$article) {
            if (in_array($article['family'], ['liqueurs', 'cocktails alcoolisés', 'cocktails sans alcool'], true)) {
                $article['legacy_name'] = $article['name'];
                $article['name'] .= ' - VIP';
            }
        }
        unset($article);

        foreach ($areaPricedArticles as $article) {
            if (isset($article['vip'])) {
                $addAreaPrices($article);
            } else {
                $addArticle(
                    $article['name'],
                    $article['hall'],
                    $article['family'],
                    $article['description'] ?? null,
                    $article['legacy_name'] ?? $article['legacy_hall_name'] ?? null,
                );
            }
        }

        foreach ($articles as $article) {
            $familyId = $families[$article['family']] ?? null;
            if ($familyId === null) {
                continue;
            }

            $legacyName = $article['legacy_name'] ?? null;
            if ($legacyName !== null && $legacyName !== $article['name']) {
                $legacyArticle = Article::query()
                    ->where('name', $legacyName)
                    ->where('familly_id', $familyId)
                    ->first();

                if ($legacyArticle !== null) {
                    $currentArticle = Article::query()
                        ->where('name', $article['name'])
                        ->where('familly_id', $familyId)
                        ->first();

                    if ($currentArticle !== null && $currentArticle->id !== $legacyArticle->id) {
                        $legacyArticle->update(['active' => false]);
                    } else {
                        $legacyArticle->update(['name' => $article['name']]);
                    }
                }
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
