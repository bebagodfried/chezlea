<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreNetworkPrintRequest;
use App\Http\Requests\UpdatePrintConfigurationRequest;
use App\Models\EvenementAudit;
use App\Models\NetworkPrintJob;
use App\Models\PrintConfiguration;
use App\Services\NetworkPrintDocument;
use App\Services\NetworkPrintService;
use App\Services\PrintLayoutPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class NetworkPrintController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $admin = $actor->hasRole('admin') && ! $actor->hasRole('superviseur');
        abort_unless($admin || $actor->canTakeOrders() || $actor->canOperateCash(), 403);
        $configuration = PrintConfiguration::current();

        return response()->json([
            'mode'     => $configuration->mode, 'can_configure' => $admin,
            'printers' => $admin ? $configuration->printers : null,
            'jobs'     => NetworkPrintJob::query()->when(! $admin, fn ($query) => $query->where('user_id', $actor->id))->latest('id')->limit(50)->get(),
        ]);
    }

    public function configure(UpdatePrintConfigurationRequest $request): JsonResponse
    {
        $configuration = DB::transaction(function () use ($request): PrintConfiguration {
            $configuration = PrintConfiguration::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $before        = $configuration->only('mode', 'printers');
            $configuration->update($request->validated());
            if ($configuration->mode === 'browser') {
                NetworkPrintJob::query()->where('status', 'pending')->update(['status' => 'paused', 'error' => 'Circuit réseau désactivé. Contrôlez le papier avant une reprise explicite.', 'updated_at' => now()]);
            }
            EvenementAudit::query()->create(['user_id' => $request->user()->id, 'action' => 'impression.configuration', 'objet_type' => 'print_configuration', 'avant' => $before, 'apres' => $configuration->only('mode', 'printers'), 'survenu_le' => now()]);

            return $configuration;
        });

        return response()->json($configuration->only('mode', 'printers'));
    }

    public function store(StoreNetworkPrintRequest $request, NetworkPrintService $prints): JsonResponse
    {
        return response()->json(['jobs' => $prints->enqueue($request->user(), $request->validated())]);
    }

    /**
     * Read-only document resolution for direct mobile printing. It returns the
     * same layout/content/guard that the network worker would print, but never
     * enqueues a server-side job: the tablet is responsible for the TCP write.
     */
    public function resolve(StoreNetworkPrintRequest $request, NetworkPrintDocument $documents, \App\Services\EscPosRenderer $renderer): JsonResponse
    {
        $data      = $request->validated();
        $resolved  = $documents->resolve($request->user(), $data);
        $printData = isset($data['dots'])
            ? array_map(function (array $document) use ($data, $renderer): array {
                $layout  = $document['layout'];
                $content = $document['content'];
                if ($data['duplicate'] ?? false) {
                    array_unshift($layout['blocks'], ['type' => 'text', 'text' => 'DUPLICATA', 'size' => 'heading', 'bold' => true, 'align' => 'center']);
                    $content = "DUPLICATA\n" . $content;
                }

                return [...$document, 'content' => $content, 'layout' => $layout, 'escpos' => base64_encode($renderer->render($layout, (int) $data['dots'], (bool) ($data['cut'] ?? true)))];
            }, $resolved)
            : $resolved;

        return response()->json(['documents' => $printData]);
    }

    public function preview(StoreNetworkPrintRequest $request, NetworkPrintDocument $documents, PrintLayoutPreview $preview): Response
    {
        $data = $request->validated();

        return $preview->response($documents->resolve($request->user(), $data), $data);
    }

    public function retry(Request $request, NetworkPrintJob $job, NetworkPrintService $prints): JsonResponse
    {
        return response()->json(['job' => $prints->retry($job, $request->user())]);
    }

    public function testPrinter(Request $request, string $destination, NetworkPrintService $prints): JsonResponse
    {
        $data = $request->validate(['cle_idempotence' => ['required', 'uuid']]);

        return response()->json(['job' => $prints->testPrinter($request->user(), $destination, $data['cle_idempotence'])]);
    }

    public function duplicate(Request $request, NetworkPrintJob $job, NetworkPrintService $prints): JsonResponse
    {
        $data = $request->validate(['cle_idempotence' => ['required', 'uuid'], 'motif' => ['required', 'string', 'min:3', 'max:500']]);

        return response()->json(['job' => $prints->duplicate($job, $request->user(), $data['cle_idempotence'], $data['motif'])]);
    }
}
