<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\KitchenQueryRequest;
use App\Http\Requests\PrintPreparationRequest;
use App\Http\Requests\StoreComplementRequest;
use App\Http\Requests\UpdatePreparationRequest;
use App\Http\Resources\PreparationResource;
use App\Models\BonPreparation;
use App\Models\Impression;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PreparationPrintService;
use App\Services\PreparationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class PreparationController extends Controller
{
    public function index(KitchenQueryRequest $request): JsonResponse
    {
        Gate::authorize('kitchen.view');
        $data  = $request->validated();
        $query = BonPreparation::query()->with(['items' => fn ($items) => $items->whereNotIn('status', ['cancelled', 'canceled'])->with('article'), 'order.table', 'order.server'])->whereNotNull('emise_le')->where('status', '!=', 'served')->whereHas('items', fn ($items) => $items->whereNotIn('status', ['cancelled', 'canceled']))
            ->whereHas('order', fn ($query) => $query->whereNotIn('status', ['cancelled', 'canceled']));
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        return new JsonResponse(PreparationResource::collection($query->oldest('emise_le')->orderBy('id')->paginate(24))->response()->getData(true));
    }

    public function complement(StoreComplementRequest $request, Order $order, OrderService $orders): JsonResponse
    {
        [$batch, $created] = $orders->complement($order, $request->validated(), $request->user());

        return new JsonResponse(new PreparationResource($batch->load(['items.article', 'impressions'])), $created ? 201 : 200);
    }

    public function update(UpdatePreparationRequest $request, BonPreparation $preparation, PreparationService $preparations): JsonResponse
    {
        $batch = $preparations->transition($preparation, $request->user(), $request->validated('status'), $request->validated('expected_status'));

        return new JsonResponse(new PreparationResource($batch->load('items.article')));
    }

    public function issue(PrintPreparationRequest $request, BonPreparation $preparation, PreparationPrintService $prints): JsonResponse
    {
        return new JsonResponse(['print_key' => $prints->generate($preparation, $request->user(), $request->validated('cle_idempotence'), true)]);
    }

    public function reprint(PrintPreparationRequest $request, BonPreparation $preparation, PreparationPrintService $prints): JsonResponse
    {
        return new JsonResponse(['print_key' => $prints->generate($preparation, $request->user(), $request->validated('cle_idempotence'), false)]);
    }

    public function document(BonPreparation $preparation, string $key): Response
    {
        Gate::authorize('preparations.print', $preparation);
        $copies = Impression::query()->where('bon_preparation_id', $preparation->id)->where('cle_idempotence', $key)->orderBy('id')->get();
        abort_unless($copies->count() === 2, 404);
        $preparation->load(['items.article', 'order.table', 'order.server']);
        $nonce = bin2hex(random_bytes(16));

        return response()->view('print.bon-preparation', ['batch' => $preparation, 'copies' => $copies, 'nonce' => $nonce, 'networkPrinting' => \App\Models\PrintConfiguration::current()->mode === 'network', 'networkDocument' => ['type' => 'preparation', 'id' => $preparation->id, 'key' => $key]])
            ->header('Content-Security-Policy', "default-src 'none'; connect-src 'self'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
