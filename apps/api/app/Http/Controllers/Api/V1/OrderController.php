<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Article;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with(['table', 'orderItems.article'])
            ->where('status', '<>', 'paid')
            ->latest();

        $user = $request->user();
        if ($user !== null && method_exists($user, 'hasRole') && $user->hasRole('serveur')) {
            $orders->where('server_id', $user->id);
        }

        if ($request->filled('table')) {
            $orders->where('table_id', $request->integer('table'));
        }

        if ($request->filled('order')) {
            $orders->where('id', $request->integer('order'));
        }

        if ($request->filled('status')) {
            $orders->where('status', $request->string('status')->toString());
        }

        return new JsonResponse(data: OrderResource::collection($orders->get()));
    }

    public function show(Order $order): JsonResponse
    {
        $order->load(['table', 'orderItems.article']);

        return new JsonResponse(data: new OrderResource($order));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $items     = $validated['items'];
        $type      = $validated['type'];
        $tableId   = $type === 'a_emporter' ? null : ($validated['table_id'] ?? null);

        $order = DB::transaction(function () use ($request, $items, $type, $tableId, $validated): Order {
            $articleIds = array_column($items, 'article_id');
            $articles   = Article::query()->whereIn('id', $articleIds)->get()->keyBy('id');

            $total = 0;
            $order = new Order;
            $order->server()->associate($request->user());
            $order->table_id        = $tableId;
            $order->type            = $type;
            $order->status          = 'pending';
            $order->commentaire     = $validated['commentaire'] ?? null;
            $order->date_validation = now();
            $order->total           = 0;
            $order->save();

            foreach ($items as $item) {
                $article = $articles->get((int) $item['article_id']);
                if (! $article instanceof Article) {
                    throw ValidationException::withMessages(['items' => 'Un article du panier n’existe plus.']);
                }

                $quantity = (int) $item['quantity'];
                if ($article->hasStock() && $article->stock !== null && $article->stock < $quantity) {
                    throw ValidationException::withMessages(['items' => "Stock insuffisant pour {$article->name}."]);
                }

                if ($article->hasStock() && $article->stock !== null) {
                    $article->stock = $article->stock - $quantity;
                    $article->save();
                }

                $orderItem = new OrderItem;
                $orderItem->order()->associate($order);
                $orderItem->article()->associate($article);
                $orderItem->quantity = $quantity;
                $orderItem->price    = (int) $article->price;
                $orderItem->status   = 'pending';
                $orderItem->save();

                $total += ((int) $article->price) * $quantity;
            }

            $order->total = $total;
            $order->save();

            return $order->load(['table', 'orderItems.article']);
        });

        return new JsonResponse(data: new OrderResource($order), status: Response::HTTP_CREATED);
    }
}
