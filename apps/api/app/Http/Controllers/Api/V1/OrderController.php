<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('orders.viewAny');
        $orders = Order::query()
            ->with(['preparations.items.article', 'table', 'orderItems.article', 'server:id,uuid,firstname,lastname,username'])->withSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"))
            ->whereNotIn('status', ['cancelled', 'canceled'])
            ->where(fn ($query) => $query->where('status', '!=', 'paid')->orWhereHas('preparations', fn ($batches) => $batches->where('status', '!=', 'served')))
            ->latest();

        $user = $request->user();
        if ($user !== null && ! $user->can('orders.viewAll')) {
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
        Gate::authorize('orders.view', $order);
        $order->load(['preparations.items.article', 'table', 'orderItems.article', 'server:id,uuid,firstname,lastname,username'])->loadSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"));

        return new JsonResponse(data: new OrderResource($order));
    }

    public function store(StoreOrderRequest $request, OrderService $orders): JsonResponse
    {
        [$order, $created] = $orders->create($request->validated(), $request->user());
        $order->load(['preparations.items.article', 'table', 'orderItems.article', 'server:id,uuid,firstname,lastname,username'])->loadSum('paiements as montant_paye', DB::raw("CASE WHEN nature = 'remboursement' THEN -montant ELSE montant END"));

        return new JsonResponse(data: new OrderResource($order), status: $created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }
}
