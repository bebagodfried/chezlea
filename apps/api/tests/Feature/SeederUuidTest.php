<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

it('seeds the whole database with valid unique UUIDs while model events are muted', function (): void {
    $this->seed(Database\Seeders\DatabaseSeeder::class);

    foreach ([Familly::class, Table::class, Article::class, User::class] as $model) {
        $records = $model::query()->get();
        expect($records)->not->toBeEmpty();
        expect($records->pluck('uuid')->unique()->count())->toBe($records->count());
        foreach ($records as $record) {
            expect(Str::isUuid($record->uuid))->toBeTrue()->and($record->id)->toBeInt();
        }
    }
    expect(User::query()->where('username', 'dev.admin')->firstOrFail()->hasRole('admin'))->toBeTrue();
});

it('keeps existing catalogue UUIDs and integer IDs when muted seeders run again', function (): void {
    $seed = fn () => $this->seed([Database\Seeders\FamilySeeder::class, Database\Seeders\TableSeeder::class, Database\Seeders\ArticleSeeder::class]);
    Model::withoutEvents($seed);
    $before = [];
    foreach ([Familly::class, Table::class, Article::class] as $model) {
        $before[$model] = $model::query()->orderBy('id')->pluck('uuid', 'id')->all();
    }
    Model::withoutEvents($seed);
    foreach ($before as $model => $identifiers) {
        expect($model::query()->orderBy('id')->pluck('uuid', 'id')->all())->toBe($identifiers);
    }
});

it('seeds the printed menu with its prices and updates matching articles idempotently', function (): void {
    $this->seed([Database\Seeders\FamilySeeder::class, Database\Seeders\ArticleSeeder::class]);

    $fish = Article::query()->where('name', 'Poisson braisé')->firstOrFail();
    expect($fish->price)->toBe(10000)
        ->and($fish->familly->name)->toBe('grillades');

    $pasta = Article::query()->where('name', 'Spaghetti Riche')->firstOrFail();
    expect($pasta->price)->toBe(2500)
        ->and($pasta->description)->toContain('saucisse');

    $fish->update(['price' => 1]);
    $this->seed(Database\Seeders\ArticleSeeder::class);

    expect(Article::query()->where('name', 'Poisson braisé')->count())->toBe(1)
        ->and($fish->fresh()->price)->toBe(10000);
});

it('keeps Hall and VIP prices as separate articles and migrates legacy drink families', function (): void {
    $this->seed([Database\Seeders\FamilySeeder::class, Database\Seeders\ArticleSeeder::class]);

    $softDrinkFamily = Familly::query()->where('name', 'sodas en canette')->firstOrFail();
    expect(Article::query()->where('name', 'Coca')->where('familly_id', $softDrinkFamily->id)->value('price'))->toBe(500)
        ->and(Article::query()->where('name', 'Coca - VIP')->where('familly_id', $softDrinkFamily->id)->value('price'))->toBe(1000);

    $beerFamily = Familly::query()->where('name', 'bières en canette')->firstOrFail();
    expect(Article::query()->where('name', 'Pils')->where('familly_id', $beerFamily->id)->value('price'))->toBe(700)
        ->and(Article::query()->where('name', 'Pils - VIP')->where('familly_id', $beerFamily->id)->value('price'))->toBe(1000);

    $pizzaFamily = Familly::query()->where('name', 'pizza')->firstOrFail();
    expect(Article::query()->where('name', 'MARGUERITA')->where('familly_id', $pizzaFamily->id)->value('price'))->toBe(3500)
        ->and(Article::query()->where('name', 'MARGUERITA - VIP')->where('familly_id', $pizzaFamily->id)->value('price'))->toBe(4500);

    $liquorFamily = Familly::query()->where('name', 'liqueurs')->firstOrFail();
    expect(Article::query()->where('name', 'Aperol - VIP')->where('familly_id', $liquorFamily->id)->value('price'))->toBe(4000)
        ->and(Article::query()->where('name', 'Aperol')->where('familly_id', $liquorFamily->id)->exists())->toBeFalse();

    $legacyFamily = Familly::query()->create(['name' => 'sucreries cannette', 'description' => 'Ancienne famille']);
    $legacyDrink  = Article::query()->create([
        'name'       => 'Coktail',
        'price'      => 1,
        'familly_id' => $legacyFamily->id,
    ]);

    $this->seed(Database\Seeders\FamilySeeder::class);
    $this->seed(Database\Seeders\ArticleSeeder::class);

    expect(Familly::query()->where('name', 'sucreries cannette')->exists())->toBeFalse()
        ->and($legacyDrink->fresh()->active)->toBeFalse()
        ->and(Article::query()->where('name', 'Cocktail')->where('familly_id', $softDrinkFamily->id)->value('price'))->toBe(500)
        ->and($legacyDrink->fresh()->familly->name)->toBe('sodas en canette');
});

it('seeds PostgreSQL with model events disabled and required UUID columns populated', function (): void {
    $database      = 'chezlea_seed_test_' . str_replace('-', '', (string) Str::uuid());
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.seed_pg_maintenance' => $configuration]);
    $maintenance = Illuminate\Support\Facades\DB::connection('seed_pg_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
    $original = config('database.default');
    try {
        config(['database.connections.seed_pg_fixture' => [...$configuration, 'database' => $database], 'telescope.storage.database.connection' => 'seed_pg_fixture']);
        $this->artisan('migrate', ['--database' => 'seed_pg_fixture', '--force' => true])->assertSuccessful();
        Illuminate\Support\Facades\DB::setDefaultConnection('seed_pg_fixture');
        $this->seed(Database\Seeders\DatabaseSeeder::class);
        foreach ([Familly::class, Table::class, Article::class, User::class] as $model) {
            expect($model::query()->count())->toBeGreaterThan(0)->and($model::query()->whereNull('uuid')->count())->toBe(0);
            expect(Str::isUuid($model::query()->firstOrFail()->uuid))->toBeTrue();
        }
    } finally {
        Illuminate\Support\Facades\DB::setDefaultConnection($original);
        Illuminate\Support\Facades\DB::purge('seed_pg_fixture');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
        Illuminate\Support\Facades\DB::purge('seed_pg_maintenance');
    }
})->skip(getenv('SEED_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled disposable PostgreSQL database.');
