<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\SyncProtocol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReceiveSyncBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return config('sync.mode') === 'replica';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'schema_version'          => ['required', 'integer', Rule::in([1])],
            'source_uuid'             => ['required', 'uuid', Rule::in([$this->header('X-Sync-Source')])],
            'events'                  => ['required', 'array', 'min:1', 'max:50'],
            'events.*'                => ['required', 'array:schema_version,event_uuid,source_uuid,sequence,occurred_at,type,object,actor_uuid,context,data'],
            'events.*.schema_version' => ['required', 'integer', Rule::in([1])],
            'events.*.event_uuid'     => ['required', 'uuid', 'distinct:strict'],
            'events.*.source_uuid'    => ['required', 'uuid', Rule::in([$this->header('X-Sync-Source')])],
            'events.*.sequence'       => ['required', 'integer', 'min:1', 'max:9007199254740991', 'distinct:strict'],
            'events.*.occurred_at'    => ['required', 'date'],
            'events.*.type'           => ['required', 'string', 'regex:/\A[a-z][a-z0-9_.]{1,79}\z/'],
            'events.*.object'         => ['required', 'array:type,uuid'],
            'events.*.object.type'    => ['required', Rule::in(SyncProtocol::TABLES)],
            'events.*.object.uuid'    => ['required', 'uuid'],
            'events.*.actor_uuid'     => ['present', 'nullable', 'uuid'],
            'events.*.context'        => ['present', 'array'],
            'events.*.data'           => ['required', 'array'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $last = 0;
            foreach ($this->input('events') as $index => $event) {
                if ($event['sequence'] <= $last || ($event['data']['uuid'] ?? null) !== $event['object']['uuid']) {
                    $validator->errors()->add("events.{$index}", 'Ordre des événements ou identifiant de l’objet incohérent.');
                }
                $last = $event['sequence'];
            }
        }];
    }
}
