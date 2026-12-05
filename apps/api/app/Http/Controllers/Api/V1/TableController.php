<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTableRequest;
use App\Http\Resources\TableResource;
use App\Models\EvenementAudit;
use App\Models\Table;
use App\Services\SyncOutbox;
use App\Services\SyncSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class TableController extends Controller
{
    public function store(StoreTableRequest $request): JsonResponse
    {
        $record = DB::transaction(function () use ($request): Table {
            $table   = Table::query()->create($request->validated());
            $actorId = (int) $request->user()->id;
            EvenementAudit::query()->create(['user_id' => $actorId, 'action' => 'table.creee', 'objet_type' => 'table', 'objet_uuid' => $table->uuid, 'apres' => SyncSnapshot::capture($table), 'survenu_le' => now()]);
            SyncOutbox::record('table.created', $table, [], $actorId);

            return $table;
        });

        return new JsonResponse(new TableResource($record), 201);
    }

    public function index(): JsonResponse
    {
        $tables = Table::query()->orderBy('id')->get();

        return new JsonResponse(data: TableResource::collection($tables));
    }
}
