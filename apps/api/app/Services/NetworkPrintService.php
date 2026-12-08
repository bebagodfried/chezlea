<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementAudit;
use App\Models\NetworkPrintJob;
use App\Models\PrintConfiguration;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class NetworkPrintService
{
    private int $lastRecovery = 0;

    public function __construct(private NetworkPrintDocument $documents, private EscPosRenderer $renderer, private NetworkPrinterTransport $transport) {}

    public function enqueue(User $actor, array $data): array
    {
        $documents = $this->documents->resolve($actor, $data);

        return DB::transaction(function () use ($actor, $documents): array {
            $configuration = PrintConfiguration::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $this->requireNetwork($configuration);
            $jobs = [];
            foreach ($documents as $document) {
                $jobs[] = NetworkPrintJob::query()->firstOrCreate(['source_key' => $document['key']], [
                    'user_id'        => $actor->id, 'document_type' => $document['type'], 'destination' => $document['destination'],
                    'endpoint'       => $configuration->printers[$document['destination']], 'content' => $document['content'], 'status' => 'pending',
                    'document_guard' => $document['guard'],
                    'layout'         => $document['layout'],
                ]);
            }

            return $jobs;
        });
    }

    public function retry(NetworkPrintJob $job, User $actor): NetworkPrintJob
    {
        $this->authorizeOwner($job, $actor);

        return DB::transaction(function () use ($job, $actor): NetworkPrintJob {
            $locked        = NetworkPrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $configuration = PrintConfiguration::current();
            $this->requireNetwork($configuration);
            $this->requireCurrentDocument($locked);
            if (! in_array($locked->status, ['failed', 'paused'], true)) {
                throw ValidationException::withMessages(['job' => 'Seul un échec avant envoi ou une demande suspendue peut être repris. Pour un envoi incertain, contrôlez le papier puis demandez un duplicata.']);
            }
            $locked->update(['status' => 'pending', 'error' => null, 'endpoint' => $configuration->printers[$locked->destination]]);
            $this->audit($actor, $locked, 'impression.reprise');

            return $locked;
        });
    }

    public function testPrinter(User $actor, string $destination, string $key): NetworkPrintJob
    {
        abort_unless($actor->hasRole('admin') && ! $actor->hasRole('superviseur'), 403);

        return DB::transaction(function () use ($actor, $destination, $key): NetworkPrintJob {
            $configuration = PrintConfiguration::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $this->requireNetwork($configuration);
            $existing = NetworkPrintJob::query()->where('source_key', 'test:' . $key)->first();
            if ($existing) {
                abort_unless($existing->destination === $destination && (int) $existing->user_id === (int) $actor->id, 422);

                return $existing;
            }
            $job = NetworkPrintJob::query()->create([
                'source_key' => 'test:' . $key, 'user_id' => $actor->id, 'document_type' => 'test', 'destination' => $destination,
                'endpoint'   => $configuration->printers[$destination], 'document_guard' => [], 'status' => 'pending',
                'content'    => "CHEZ LÉA\nTEST D’IMPRESSION — " . mb_strtoupper($destination) . "\n" . now()->format('d/m/Y H:i') . "\nÉté, crème, riz épicé\n0123456789 — 1 500 FCFA\nVérifier largeur, accents et découpe.",
                'layout'     => (new ThermalTicketLayout('TEST — ' . mb_strtoupper($destination)))
                    ->text(now()->format('d/m/Y H:i'), 'small', false, 'center')
                    ->text('Été, crème, riz épicé', 'normal', true)
                    ->columns('Qté / Article', 'Montant', false, 'small')
                    ->item(2, 'Produit de démonstration', '1 000 FCFA', null, 'Sans piment')
                    ->rule()->columns('TOTAL', '1 000 FCFA', true)
                    ->text('Vérifier largeur, accents et découpe.', 'small', false, 'center')->snapshot(),
            ]);
            $this->audit($actor, $job, 'impression.test');

            return $job;
        });
    }

    public function duplicate(NetworkPrintJob $job, User $actor, string $key, string $reason): NetworkPrintJob
    {
        $this->authorizeOwner($job, $actor);

        return DB::transaction(function () use ($job, $actor, $key, $reason): NetworkPrintJob {
            $locked        = NetworkPrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $configuration = PrintConfiguration::current();
            $this->requireNetwork($configuration);
            $this->requireCurrentDocument($locked);
            $existing = NetworkPrintJob::query()->where('source_key', 'duplicate:' . $key)->first();
            if ($existing) {
                if ((int) $existing->original_id !== (int) $locked->id || $existing->motif !== $reason || (int) $existing->user_id !== (int) $actor->id) {
                    throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé désigne déjà une autre demande.']);
                }

                return $existing;
            }
            if (! in_array($locked->status, ['sent', 'uncertain'], true)) {
                throw ValidationException::withMessages(['job' => 'Attendez la fin de l’envoi ou reprenez l’échec avant de demander un duplicata.']);
            }
            $copy = NetworkPrintJob::query()->create([
                'user_id'        => $actor->id, 'source_key' => 'duplicate:' . $key,
                'document_type'  => $locked->document_type, 'destination' => $locked->destination,
                'endpoint'       => $configuration->printers[$locked->destination], 'content' => "DUPLICATA\n" . $locked->content,
                'original_id'    => $locked->id, 'motif' => $reason, 'status' => 'pending',
                'document_guard' => $locked->document_guard,
                'layout'         => $this->duplicateLayout($locked),
            ]);
            $this->audit($actor, $copy, 'impression.duplicata');

            return $copy;
        });
    }

    public function dispatchPending(int $limit = 10, ?string $destination = null): int
    {
        if ($destination !== null && ! in_array($destination, ['caisse', 'cuisine'], true)) {
            throw new InvalidArgumentException('Destination d’impression invalide.');
        }
        if (config('sync.mode') === 'replica' || PrintConfiguration::current()->mode !== 'network') {
            return 0;
        }
        if (time() - $this->lastRecovery >= 30) {
            NetworkPrintJob::query()->whereIn('status', ['processing', 'sending'])->where('updated_at', '<', now()->subMinutes(2))
                ->update(['status' => 'uncertain', 'error' => 'Traitement interrompu : contrôlez le papier avant un duplicata.', 'updated_at' => now()]);
            $this->lastRecovery = time();
        }
        $processed = 0;
        foreach (NetworkPrintJob::query()->where('status', 'pending')->when($destination !== null, fn ($query) => $query->where('destination', $destination))->oldest('id')->limit($limit)->get() as $job) {
            $endpoint = $job->endpoint;
            $lock     = Cache::store('file')->lock('printer-' . hash('sha256', $endpoint['host'] . ':' . $endpoint['port']), 90);
            if (! $lock->get()) {
                continue;
            }
            try {
                $claimed = DB::transaction(function () use ($job): ?NetworkPrintJob {
                    $locked = NetworkPrintJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status !== 'pending') {
                        return null;
                    }
                    $locked->update(['status' => 'processing', 'attempts' => $locked->attempts + 1, 'error' => null]);

                    return $locked;
                });
                if (! $claimed) {
                    continue;
                }
                $processed++;
                try {
                    $this->requireCurrentDocument($claimed);
                    $bytes = $this->renderer->render($claimed->layout ?? $claimed->content, (int) $endpoint['dots'], (bool) $endpoint['cut']);
                    $claimed->update(['status' => 'sending']);
                    $this->transport->send($endpoint, $bytes);
                    $claimed->update(['status' => 'sent', 'sent_at' => now()]);
                } catch (Throwable $error) {
                    $uncertain = $error instanceof NetworkPrintTransferException ? $error->uncertain : $claimed->status === 'sending';
                    $obsolete  = $error instanceof ValidationException;
                    $claimed->update(['status' => $obsolete ? 'obsolete' : ($uncertain ? 'uncertain' : 'failed'), 'error' => $obsolete ? 'Commande modifiée ou annulée : ouvrez un nouveau document avant d’imprimer.' : ($uncertain ? 'Envoi incertain : contrôlez le papier avant un duplicata.' : 'Échec avant envoi : vérifiez la configuration et l’imprimante, puis réessayez.')]);
                    report($error);
                }
            } finally {
                $lock->release();
            }
        }

        return $processed;
    }

    private function requireNetwork(PrintConfiguration $configuration): void
    {
        if ($configuration->mode !== 'network') {
            throw ValidationException::withMessages(['mode' => 'L’impression réseau centralisée est désactivée.']);
        }
    }

    private function duplicateLayout(NetworkPrintJob $job): array
    {
        $layout = $job->layout ?? ThermalTicketLayout::legacy($job->content);
        array_unshift($layout['blocks'], ['type' => 'text', 'text' => 'DUPLICATA', 'size' => 'heading', 'bold' => true, 'align' => 'center']);

        return $layout;
    }

    private function requireCurrentDocument(NetworkPrintJob $job): void
    {
        $guard = $job->document_guard;
        if (\App\Models\Order::query()->whereIn('id', $guard['orders'] ?? [])->whereIn('status', ['cancelled', 'canceled'])->exists()
            || \App\Models\OrderItem::query()->whereIn('id', $guard['items'] ?? [])->whereIn('status', ['cancelled', 'canceled'])->exists()) {
            throw ValidationException::withMessages(['document' => 'Commande modifiée ou annulée. Générez un nouveau document.']);
        }
    }

    private function authorizeOwner(NetworkPrintJob $job, User $actor): void
    {
        $testOperator = $job->document_type === 'test' && $actor->hasRole('admin') && ! $actor->hasRole('superviseur');
        abort_unless(($testOperator || $actor->canTakeOrders() || $actor->canOperateCash()) && (int) $job->user_id === (int) $actor->id, 403);
    }

    private function audit(User $actor, NetworkPrintJob $job, string $action): void
    {
        EvenementAudit::query()->create(['user_id' => $actor->id, 'action' => $action, 'objet_type' => 'network_print_job', 'objet_uuid' => $job->uuid, 'motif' => $job->motif, 'apres' => ['destination' => $job->destination, 'original_id' => $job->original_id], 'survenu_le' => now()]);
    }
}
