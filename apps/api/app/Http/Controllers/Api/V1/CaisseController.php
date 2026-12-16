<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloseCaisseRequest;
use App\Http\Requests\OpenCaisseRequest;
use App\Http\Requests\StoreEncaissementRequest;
use App\Models\Decaissement;
use App\Models\Encaissement;
use App\Models\EvenementAudit;
use App\Models\Impression;
use App\Models\Remboursement;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\CashPolicyService;
use App\Services\EncaissementService;
use App\Services\OrderTicketDetails;
use App\Services\SyncOutbox;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CaisseController extends Controller
{
    public function __construct(private CaisseService $caisse, private EncaissementService $encaissements) {}

    public function index(Request $request): JsonResponse
    {
        $canManage = $request->user()->canOperateCash();
        $userId    = (int) $request->user()->id;
        $current   = $canManage ? SessionCaisse::query()->where('user_id', $userId)->whereNull('cloturee_le')->first() : null;
        $sessions  = SessionCaisse::query()->when($canManage, fn ($query) => $query->where('user_id', $userId))->latest('id')->limit(30)->get();
        $closures  = EvenementAudit::query()
            ->where('action', 'caisse.cloturee')
            ->where('objet_type', 'session_caisse')
            ->whereIn('objet_uuid', $sessions->pluck('uuid'))
            ->orderBy('id')
            ->get()->keyBy('objet_uuid');
        $motifs        = $closures->map(fn (EvenementAudit $event) => $event->motif);
        $bilan         = $current ? $this->caisse->bilan($current) : null;
        $encaissements = Encaissement::query()->when($canManage, fn ($query) => $query->where('user_id', $userId))->latest('id')->limit(50)->get();

        $cashiers = User::withTrashed()->whereIn('id', $sessions->pluck('user_id')->merge($encaissements->pluck('user_id'))->unique())->pluck('username', 'id');

        return new JsonResponse([
            'can_manage'     => $canManage,
            'policy'         => CashPolicyService::current(),
            'can_configure'  => $request->user()->hasRole('admin') && ! $request->user()->hasRole('superviseur'),
            'decaissements'  => Decaissement::query()->when($canManage, fn ($query) => $query->where('user_id', $userId))->latest('id')->limit(50)->get(),
            'remboursements' => Remboursement::query()->when($canManage, fn ($query) => $query->where('user_id', $userId))->latest('id')->limit(50)->get(),
            'today'          => now()->toDateString(),
            'current'        => $current ? [
                'id'                  => $current->getKey(),
                'date_operationnelle' => $current->getAttribute('date_operationnelle')?->format('Y-m-d'),
                'fond_initial'        => (string) $current->getAttribute('fond_initial'),
                'attendu'             => $bilan['attendu'],
                'bilan'               => $bilan,
                'ouverte_le'          => $current->getAttribute('ouverte_le'),
            ] : null,
            'sessions' => $sessions->map(fn (SessionCaisse $s) => [
                'id'                  => $s->getKey(),
                'user_id'             => $s->user_id, 'cashier' => $cashiers->get($s->user_id, 'Compte indisponible'),
                'date_operationnelle' => $s->getAttribute('date_operationnelle')?->format('Y-m-d'),
                'fond_initial'        => (string) $s->getAttribute('fond_initial'),
                'montant_attendu'     => $s->montant_attendu ?? ($closures->get($s->uuid)?->apres['attendu'] ?? null),
                'bilan_cloture'       => $s->bilan_cloture,
                'montant_compte'      => $s->getAttribute('montant_compte') ? (string) $s->getAttribute('montant_compte') : null,
                'ecart'               => $s->getAttribute('ecart') ? (string) $s->getAttribute('ecart') : null,
                'ouverte_le'          => $s->getAttribute('ouverte_le'),
                'cloturee_le'         => $s->getAttribute('cloturee_le'),
                'motif_ecart'         => $motifs->get($s->getAttribute('uuid')),
            ])->values(),
            'encaissements' => $encaissements->map(fn (Encaissement $e) => [
                'id'             => $e->getKey(),
                'user_id'        => $e->user_id, 'cashier' => $cashiers->get($e->user_id, 'Compte indisponible'),
                'uuid'           => $e->getAttribute('uuid'),
                'montant_recu'   => $e->montant_recu,
                'monnaie_rendue' => $e->monnaie_rendue,
                'montant'        => (string) $e->getAttribute('montant'),
                'remise'         => (string) $e->getAttribute('remise'),
                'mode'           => $e->getAttribute('mode'),
                'order_ids'      => $e->getAttribute('order_ids'),
                'encaisse_le'    => $e->getAttribute('encaisse_le'),
            ])->values(),
        ]);
    }

    public function open(OpenCaisseRequest $request): JsonResponse
    {
        $session = $this->caisse->ouvrir((int) $request->user()->id, $request->string('fond_initial')->toString(), $request->string('date_operationnelle')->toString());

        return new JsonResponse(['id' => $session->getKey(), 'uuid' => $session->getAttribute('uuid')], Response::HTTP_CREATED);
    }

    public function close(CloseCaisseRequest $request, SessionCaisse $session): JsonResponse
    {
        $closed = $this->caisse->cloturer((int) $session->getKey(), (int) $request->user()->id, $request->string('montant_compte')->toString(), $request->input('motif_ecart'));

        return new JsonResponse(['id' => $closed->getKey(), 'ecart' => (string) $closed->getAttribute('ecart')]);
    }

    public function report(Request $request, SessionCaisse $session): Response
    {
        $user = $request->user();
        abort_unless($user && ($user->hasRole('admin') || $user->hasRole('superviseur') || (int) $session->getAttribute('user_id') === (int) $user->id), 403);
        $session        = SessionCaisse::query()->findOrFail($session->getKey());
        $cashier        = User::query()->find($session->getAttribute('user_id'));
        $motif          = EvenementAudit::query()->where('action', 'caisse.cloturee')->where('objet_type', 'session_caisse')->where('objet_uuid', $session->getAttribute('uuid'))->latest('id')->value('motif');
        $encaissements  = Encaissement::query()->where('session_caisse_id', $session->getKey())->orderBy('encaisse_le')->orderBy('id')->get();
        $decaissements  = Decaissement::query()->where('session_caisse_id', $session->getKey())->orderBy('survenu_le')->orderBy('id')->get();
        $remboursements = Remboursement::query()->where('session_caisse_id', $session->getKey())->orderBy('encaisse_le')->orderBy('id')->get();
        $bilan          = $session->getAttribute('bilan_cloture') ?: $this->caisse->bilan($session);
        $printNonce     = bin2hex(random_bytes(16));

        $html = view('print.rapport-caisse', [
            'printNonce'      => $printNonce,
            'session'         => $session,
            'cashier'         => $cashier,
            'motif'           => $motif,
            'encaissements'   => $encaissements,
            'decaissements'   => $decaissements,
            'remboursements'  => $remboursements,
            'bilan'           => $bilan,
            'networkPrinting' => \App\Models\PrintConfiguration::current()->mode === 'network',
            'networkDocument' => ['type' => 'cash_report', 'id' => $session->getKey()],
        ])->render();

        return response($html)
            ->header('Content-Security-Policy', "default-src 'none'; connect-src 'self'; style-src 'unsafe-inline'; img-src 'self' data:; script-src 'nonce-{$printNonce}'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function store(StoreEncaissementRequest $request): JsonResponse
    {
        $data  = $request->validated();
        $event = $this->encaissements->encaisser(
            (int) $request->user()->id,
            (int) $data['session_caisse_id'],
            array_map('intval', $data['order_ids']),
            Montant::decimal(Montant::centimes((string) $data['montant'])),
            Montant::decimal(Montant::centimes((string) ($data['remise'] ?? '0'))),
            (string) $data['mode'],
            (string) $data['cle_idempotence'],
            isset($data['montant_recu']) ? (string) $data['montant_recu'] : null,
        );

        return new JsonResponse([
            'id'             => $event->getKey(),
            'uuid'           => $event->getAttribute('uuid'),
            'montant'        => (string) $event->getAttribute('montant'),
            'remise'         => (string) $event->getAttribute('remise'),
            'montant_recu'   => $event->montant_recu,
            'monnaie_rendue' => $event->monnaie_rendue,
            'details'        => $event->getAttribute('details'),
        ], Response::HTTP_CREATED);
    }

    public function receipt(Request $request, Encaissement $encaissement): Response
    {
        abort_unless((int) $encaissement->user_id === (int) $request->user()->id, 403);
        $encaissement = Encaissement::query()->findOrFail($encaissement->getKey());
        $cashier      = User::query()->find($encaissement->getAttribute('user_id'));
        $details      = OrderTicketDetails::forReceipt($encaissement);
        $copies       = [
            ['type' => 'client', 'code' => 'reglement_client'],
        ];

        DB::transaction(function () use ($encaissement, $request, $copies): void {
            $locked = Encaissement::query()->whereKey($encaissement->getKey())->lockForUpdate()->firstOrFail();
            foreach ($copies as $copy) {
                $previous   = Impression::query()->where('encaissement_id', $locked->getKey())->where('type', $copy['code'])->latest('id')->first();
                $impression = Impression::query()->create([
                    'encaissement_id'       => $locked->getKey(),
                    'user_id'               => $request->user()?->id,
                    'type'                  => $copy['code'],
                    'impression_origine_id' => $previous?->getKey(),
                    'statut'                => 'pdf_genere',
                    'tentatives'            => 1,
                ]);
                SyncOutbox::record('impression.created', $impression, ['type' => $copy['code'], 'encaissement_id' => $locked->getKey()]);
            }
        });

        $printNonce = bin2hex(random_bytes(16));
        $html       = view('print.recu-caisse', [
            'printNonce'      => $printNonce,
            'encaissement'    => $encaissement,
            'details'         => $details,
            'cashier'         => $cashier,
            'date'            => now()->format('d/m/Y H:i'),
            'copies'          => $copies,
            'networkPrinting' => \App\Models\PrintConfiguration::current()->mode === 'network',
            'networkDocument' => ['type' => 'receipt', 'id' => $encaissement->id],
        ])->render();

        return response($html)->header('Content-Security-Policy', "default-src 'none'; connect-src 'self'; style-src 'unsafe-inline'; img-src 'self' data:; script-src 'nonce-{$printNonce}'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
