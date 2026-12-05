<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\SyncOutbox;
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
            ->with(['table', 'orderItems.article', 'server:id,firstname,lastname,username'])->withSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"))
            ->whereNotIn('status', ['paid', 'cancelled', 'canceled'])
            ->latest();

        $user = $request->user();
        if ($user !== null && method_exists($user, 'hasRole') && $user->hasRole('serveur') && ! $user->can('cash.manage')) {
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
        $order->load(['table', 'orderItems.article', 'server:id,firstname,lastname,username'])->loadSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"));

        return new JsonResponse(data: new OrderResource($order));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $items     = $validated['items'];
        $type      = $validated['type'];
        $tableId   = $type === 'a_emporter' ? null : ($validated['table_id'] ?? null);
        $key       = isset($validated['cle_idempotence']) ? (string) $validated['cle_idempotence'] : null;

        if ($key !== null) {
            $existing = Order::query()
                ->where('cle_idempotence', $key)
                ->where('server_id', $request->user()?->id)
                ->with(['table', 'orderItems.article', 'server:id,firstname,lastname,username'])->withSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"))
                ->first();
            if ($existing instanceof Order) {
                return new JsonResponse(data: new OrderResource($existing), status: Response::HTTP_OK);
            }
        }

        $order = DB::transaction(function () use ($request, $items, $type, $tableId, $validated, $key): Order {
            $articleIds = array_column($items, 'article_id');
            $articles   = Article::query()->whereIn('id', $articleIds)->get()->keyBy('id');

            $total = 0;
            $order = new Order;
            $order->server()->associate($request->user());
            $order->cle_idempotence = $key;
            $order->table_id        = $tableId;
            $order->type            = $type;
            $order->status          = 'pending';
            $order->commentaire     = $validated['commentaire'] ?? null;
            $order->date_validation = now();
            $order->total           = 0;
            $order->save();

            foreach ($items as $item) {
                $article = Article::query()->whereKey((int) $item['article_id'])->lockForUpdate()->first();
                if (! $article instanceof Article) {
                    throw ValidationException::withMessages(['items' => 'Un article du panier n’existe plus.']);
                }

                $quantity = (int) $item['quantity'];
                $stock    = $article->stock ?? 0;
                if ($article->hasStock()) {
                    if ($stock < $quantity) {
                        throw ValidationException::withMessages(['items' => "Stock insuffisant pour {$article->name}."]);
                    }
                    $article->stock = $stock - $quantity;
                    $article->save();
                }

                $orderItem = new OrderItem;
                $orderItem->order()->associate($order);
                $orderItem->article()->associate($article);
                $orderItem->quantity = $quantity;
                $orderItem->price    = (int) $article->price;
                $orderItem->status   = 'pending';
                $orderItem->save();

                if ($article->hasStock()) {
                    MouvementStock::query()->create([
                        'article_id'    => $article->getKey(),
                        'user_id'       => $request->user()?->id,
                        'order_item_id' => $orderItem->getKey(),
                        'nature'        => 'vente',
                        'quantite'      => $quantity,
                        'stock_avant'   => $stock,
                        'stock_apres'   => $stock - $quantity,
                        'motif'         => 'Validation commande ' . ($order->getAttribute('uuid') ?? $order->getKey()),
                        'survenu_le'    => now(),
                    ]);
                }

                $total += $orderItem->price * $quantity;
            }

            $order->total = $total;
            $order->save();

            EvenementAudit::query()->create([
                'user_id'    => $request->user()?->id,
                'action'     => 'commande.validee',
                'objet_type' => 'order',
                'objet_uuid' => $order->getAttribute('uuid'),
                'apres'      => ['order_id' => $order->getKey(), 'total' => $total, 'type' => $type],
                'survenu_le' => now(),
            ]);
            SyncOutbox::record('order.validated', $order, ['order_id' => $order->getKey(), 'total' => $total]);

            return $order;
        });

        $order->load(['table', 'orderItems.article', 'server:id,firstname,lastname,username'])->loadSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"));

        return new JsonResponse(data: new OrderResource($order), status: Response::HTTP_CREATED);
    }
}
