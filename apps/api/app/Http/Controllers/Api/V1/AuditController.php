<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuditQueryRequest;
use App\Models\EvenementAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class AuditController extends Controller
{
    public function __invoke(AuditQueryRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $start   = isset($filters['start_date']) ? CarbonImmutable::parse($filters['start_date'])->startOfDay() : CarbonImmutable::today()->subDays(29);
        $end     = isset($filters['end_date']) ? CarbonImmutable::parse($filters['end_date'])->startOfDay() : CarbonImmutable::today();
        $events  = EvenementAudit::query()->with('actor:id,username,deleted_at')
            ->where('survenu_le', '>=', $start)->where('survenu_le', '<', $end->addDay())
            ->when($request->filled('actor_id'), fn ($query) => $query->where('user_id', $filters['actor_id']))
            ->when($request->filled('action'), fn ($query) => $query->where('action', $filters['action']))
            ->when($request->filled('object_uuid'), fn ($query) => $query->where('objet_uuid', $filters['object_uuid']))
            ->orderByDesc('survenu_le')->orderByDesc('id')->paginate(25);

        return response()->json([
            'filters'  => [...$filters, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
            'timezone' => config('app.timezone'),
            'events'   => ['data' => $events->map(fn (EvenementAudit $event): array => [
                'id'          => $event->id, 'uuid' => $event->uuid, 'action' => $event->action,
                'actor'       => $event->actor?->username ?? 'Système / compte indisponible', 'actor_id' => $event->user_id,
                'object_type' => $event->objet_type, 'object_uuid' => $event->objet_uuid,
                'reason'      => $event->motif, 'before' => $event->avant, 'after' => $event->apres,
                'occurred_at' => $event->survenu_le->toIso8601String(),
            ]), 'page' => $events->currentPage(), 'last_page' => $events->lastPage(), 'total' => $events->total()],
            'actions' => EvenementAudit::query()->select('action')->distinct()->orderBy('action')->pluck('action'),
            'actors'  => User::withTrashed()->whereIn('id', EvenementAudit::query()->select('user_id'))->orderBy('username')->get(['id', 'username'])->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->username]),
        ]);
    }
}
