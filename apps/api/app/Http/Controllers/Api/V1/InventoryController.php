<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\InventoryRequest;
use App\Http\Requests\StoreStockMovementRequest;
use App\Models\Article;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index(InventoryRequest $request): JsonResponse
    {
        $query = Article::query()->with('familly:id,name')->orderBy('name')->orderBy('id');
        if ($request->filled('q')) {
            $query->where('name', 'like', '%' . $request->string('q') . '%');
        }
        match ($request->input('stock')) {
            'tracked'   => $query->whereNotNull('stock'),
            'untracked' => $query->whereNull('stock'),
            'low'       => $query->where('stock', '>', 0)->whereColumn('stock', '<=', 'stock_threshold'),
            'out'       => $query->where('stock', 0),
            default     => null,
        };
        $articles  = $query->paginate(24);
        $movements = DB::table('mouvements_stock as m')->join('articles as a', 'a.id', '=', 'm.article_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->when($request->filled('q'), fn ($q) => $q->where('a.name', 'like', '%' . $request->string('q') . '%'))->select('m.*', 'a.name as article', 'u.username as user')->latest('m.id')->paginate(25, ['*'], 'movement_page');

        return response()->json([
            'can_manage' => $request->user()->hasRole('admin') && ! $request->user()->hasRole('superviseur'),
            'summary'    => ['tracked' => Article::query()->whereNotNull('stock')->count(), 'untracked' => Article::query()->whereNull('stock')->count(), 'low' => Article::query()->where('stock', '>', 0)->whereColumn('stock', '<=', 'stock_threshold')->count(), 'out' => Article::query()->where('stock', 0)->count()],
            'articles'   => ['data' => $articles->map(fn (Article $a): array => ['id' => $a->id, 'name' => $a->name, 'stock' => $a->stock, 'active' => $a->active, 'unit' => $a->unit, 'stock_threshold' => $a->stock_threshold, 'family' => $a->familly?->name]), 'page' => $articles->currentPage(), 'last_page' => $articles->lastPage(), 'total' => $articles->total()],
            'movements'  => ['data' => $movements->items(), 'page' => $movements->currentPage(), 'last_page' => $movements->lastPage(), 'total' => $movements->total()],
        ]);
    }

    public function store(StoreStockMovementRequest $request, Article $article, InventoryService $inventory): JsonResponse
    {
        $movement = $inventory->adjust((int) $article->id, (int) $request->user()->id, $request->validated());

        return response()->json(['id' => $movement->id, 'stock' => (int) $movement->stock_apres], 201);
    }
}
