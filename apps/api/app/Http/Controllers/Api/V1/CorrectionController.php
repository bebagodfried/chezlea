<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CorrectionQueryRequest;
use App\Http\Requests\StoreCancellationRequest;
use App\Http\Requests\StoreCashOutflowRequest;
use App\Http\Requests\StoreRefundRequest;
use App\Http\Requests\UpdateCashPolicyRequest;
use App\Http\Resources\CorrectionResource;
use App\Models\Order;
use App\Models\Paiement;
use App\Services\CashPolicyService;
use App\Services\CorrectionService;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CorrectionController extends Controller
{
    public function index(CorrectionQueryRequest $request): JsonResponse
    {
        $orders = Order::query()->with(['table', 'server:id,uuid,firstname,lastname,username', 'orderItems.article', 'annulations', 'remboursements', 'paiements' => fn ($query) => $query->withSum('remboursements as montant_rembourse_centimes', DB::raw('ROUND(montant * 100)'))])
            ->withSum('annulations as montant_annule_centimes', DB::raw('ROUND(montant * 100)'))->withSum('paiements as montant_paye_centimes', DB::raw("CASE WHEN nature = 'remboursement' THEN -ROUND(montant * 100) ELSE ROUND(montant * 100) END"));
        if ($request->filled('order')) {
            $orders->whereKey($request->integer('order'));
        }
        if ($request->filled('status')) {
            $orders->whereIn('status', $request->input('status') === 'cancelled' ? ['cancelled', 'canceled'] : [$request->input('status')]);
        }

        return new JsonResponse(CorrectionResource::collection($orders->latest('id')->paginate(12))->response()->getData(true));
    }

    public function cancel(StoreCancellationRequest $request, Order $order, CorrectionService $corrections): JsonResponse
    {
        $data  = $request->validated();
        $event = $corrections->cancel($order, $request->user(), array_map('intval', $data['order_item_ids']), $data['motif'], (bool) $data['restituer_stock'], $data['cle_idempotence']);

        return new JsonResponse(['id' => $event->id, 'uuid' => $event->uuid, 'montant' => $event->montant], 201);
    }

    public function refund(StoreRefundRequest $request, Paiement $paiement, CorrectionService $corrections): JsonResponse
    {
        $data  = $request->validated();
        $event = $corrections->refund($paiement, $request->user(), (int) $data['session_caisse_id'], Montant::decimal(Montant::centimes((string) $data['montant'])), $data['motif'], $data['cle_idempotence']);

        return new JsonResponse(['id' => $event->id, 'uuid' => $event->uuid, 'montant' => $event->montant, 'mode' => $event->mode], 201);
    }

    public function outflow(StoreCashOutflowRequest $request, CorrectionService $corrections): JsonResponse
    {
        $data  = $request->validated();
        $event = $corrections->outflow($request->user(), (int) $data['session_caisse_id'], Montant::decimal(Montant::centimes((string) $data['montant'])), $data['categorie'], $data['motif'], $data['reference'] ?? null, $data['cle_idempotence']);

        return new JsonResponse(['id' => $event->id, 'uuid' => $event->uuid], 201);
    }

    public function policy(UpdateCashPolicyRequest $request, CashPolicyService $policy): JsonResponse
    {
        return new JsonResponse($policy->update($request->user(), $request->validated()));
    }
}
