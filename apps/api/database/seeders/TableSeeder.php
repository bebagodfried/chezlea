<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Table;
use Illuminate\Database\Seeder;

class TableSeeder extends Seeder
{
    public function run(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $label = sprintf('Table N%02d', $i);
            Table::query()->updateOrCreate(['label' => $label], ['label' => $label, 'description' => '']);
        }
    }
}
