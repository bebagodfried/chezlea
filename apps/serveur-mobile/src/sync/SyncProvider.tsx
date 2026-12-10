import React, {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
} from 'react';
import { AppState, type AppStateStatus } from 'react-native';
import NetInfo from '@react-native-community/netinfo';
import { useActiveAuth } from '../auth/AuthProvider';
import { ApiError } from '../api/client';
import {
  createComplement,
  createOrder,
  fetchOrdersForTable,
} from '../api/endpoints';
import type {
  CreateOrderPayload,
  Order,
  Preparation,
  PrintersConfig,
  PrintJob,
  QueuedOrder,
  QueuedOrderSnapshot,
} from '../types';
import {
  defaultPrinters,
  executePrintJob,
  makePrintJob,
  normalizePrinter,
} from '../print/service';
import { createRequestKey } from '../utils';
import {
  addPrintJobs as addPrintJobsToLedger,
  addQueueItem,
  classifyApiFailure,
  removeQueueItem,
  retryableQueue,
} from '../offline/queue';

export type SubmitOutcome =
  | {
      status: 'confirmed';
      localId: string;
      orderId: number;
      order?: Order;
      complement?: Preparation;
    }
  | {
      status: 'queued';
      localId: string;
      message: string;
      authRequired: boolean;
      network: boolean;
    }
  | {
      status: 'rejected';
      localId: string;
      message: string;
    };

type SyncContextValue = {
  online: boolean | null;
  queue: QueuedOrder[];
  printJobs: PrintJob[];
  printers: PrintersConfig;
  syncing: boolean;
  printing: boolean;
  lastSyncAt: string | null;
  lastError: string | null;
  pendingPrintCount: number;
  submitOrder: (input: {
    payload: CreateOrderPayload;
    snapshot: QueuedOrderSnapshot;
  }) => Promise<SubmitOutcome>;
  syncNow: () => Promise<void>;
  retryQueueItem: (localId: string) => Promise<void>;
  savePrinters: (config: PrintersConfig) => Promise<void>;
  testPrinter: (
    destination: 'caisse' | 'cuisine',
    config?: PrintersConfig['caisse'],
  ) => Promise<PrintJob>;
  retryPrintJob: (jobId: string) => Promise<void>;
  reprintJob: (jobId: string) => Promise<void>;
  printTableTicket: (order: Order) => Promise<PrintJob>;
  refreshPrintJobs: () => Promise<void>;
  reportOnline: (online: boolean) => void;
  clearError: () => void;
};

const SyncContext = createContext<SyncContextValue | null>(null);

function normalizePrinters(config: PrintersConfig | null): PrintersConfig {
  const base = defaultPrinters();
  if (!config) return base;
  return {
    caisse: normalizePrinter({ ...base.caisse, ...config.caisse }),
    cuisine: normalizePrinter({ ...base.cuisine, ...config.cuisine }),
  };
}

function upsertOrder(cacheOrders: Order[], order: Order): Order[] {
  const index = cacheOrders.findIndex((entry) => entry.id === order.id);
  if (index < 0) return [order, ...cacheOrders];
  const next = [...cacheOrders];
  next[index] = { ...next[index], ...order };
  return next;
}

function labelForOrder(order: Order): string {
  if (order.type === 'a_emporter') return 'À emporter';
  return order.table ?? (order.table_id ? `Table #${order.table_id}` : 'Sur place');
}

export function SyncProvider({ children }: { children: React.ReactNode }) {
  const { client, store, user } = useActiveAuth();
  const [online, setOnline] = useState<boolean | null>(null);
  const [queue, setQueue] = useState<QueuedOrder[]>([]);
  const [printJobs, setPrintJobs] = useState<PrintJob[]>([]);
  const [printers, setPrinters] = useState<PrintersConfig>(defaultPrinters());
  const [syncing, setSyncing] = useState(false);
  const [printing, setPrinting] = useState(false);
  const [lastSyncAt, setLastSyncAt] = useState<string | null>(null);
  const [lastError, setLastError] = useState<string | null>(null);

  const syncLock = useRef(false);
  const printLock = useRef(false);
  const queueRef = useRef<QueuedOrder[]>([]);
  const jobsRef = useRef<PrintJob[]>([]);
  const printersRef = useRef<PrintersConfig>(defaultPrinters());
  const mounted = useRef(true);
  const userId = user.id;

  const publishQueue = useCallback(
    async (next: QueuedOrder[]) => {
      queueRef.current = next;
      if (mounted.current) setQueue(next);
      await store.saveQueue(next);
    },
    [store],
  );

  const publishJobs = useCallback(
    async (next: PrintJob[]) => {
      const ordered = [...next].sort((left, right) =>
        right.createdAt.localeCompare(left.createdAt),
      );
      jobsRef.current = ordered;
      if (mounted.current) setPrintJobs(ordered);
      await store.savePrintJobs(ordered);
    },
    [store],
  );

  const updateJob = useCallback(
    async (job: PrintJob) => {
      const current = jobsRef.current;
      const index = current.findIndex((entry) => entry.id === job.id);
      const next =
        index < 0
          ? [job, ...current]
          : current.map((entry) => (entry.id === job.id ? job : entry));
      await publishJobs(next);
    },
    [publishJobs],
  );

  const runPrintQueue = useCallback(async () => {
    if (printLock.current) return;
    printLock.current = true;
    if (mounted.current) setPrinting(true);
    try {
      for (;;) {
        const next = jobsRef.current.find((job) => job.state === 'pending');
        if (!next) break;
        await executePrintJob({
          client,
          printers: printersRef.current,
          job: next,
          persist: updateJob,
        });
      }
    } catch (error) {
      if (mounted.current) {
        setLastError(
          error instanceof Error
            ? error.message
            : 'Impossible de finaliser la file d’impression.',
        );
      }
    } finally {
      printLock.current = false;
      if (mounted.current) setPrinting(false);
    }
  }, [client, updateJob]);

  const addPrintJobs = useCallback(
    async (jobs: PrintJob[], dedupe = true): Promise<number> => {
      if (!jobs.length) return 0;
      const existing = jobsRef.current;
      const next = dedupe
        ? addPrintJobsToLedger(existing, jobs)
        : [...jobs, ...existing];
      const created = next.length - existing.length;
      if (created <= 0) return 0;
      await publishJobs(next);
      return created;
    },
    [publishJobs],
  );

  const acknowledgeOrder = useCallback(
    async (item: QueuedOrder, order: Order) => {
      const cache = await store.loadOrders();
      const orders = upsertOrder(cache?.orders ?? [], order);
      await store.saveOrders({ orders, syncedAt: new Date().toISOString() });

      const prep = order.preparations?.find((entry) => entry.numero === 1);
      const jobs: PrintJob[] = [];
      if (prep?.print_key) {
        jobs.push(
          makePrintJob({
            userId,
            kind: 'preparation',
            destination: 'cuisine',
            documentType: 'bon_cuisine',
            label: `Commande #${order.id} — bon cuisine`,
            request: {
              type: 'preparation',
              id: prep.id,
              key: prep.print_key,
            },
            localOrderId: item.localId,
            orderId: order.id,
          }),
        );
      } else {
        jobs.push(
          makePrintJob({
            userId,
            kind: 'preparation',
            destination: 'cuisine',
            documentType: 'bon_cuisine',
            label: `Commande #${order.id} — bon cuisine (clé manquante)`,
            localOrderId: item.localId,
            orderId: order.id,
          }),
        );
      }

      let orderIds = [order.id];
      if (order.type === 'sur_place' && order.table_id) {
        try {
          const tableOrders = await fetchOrdersForTable(client, order.table_id);
          const ids = tableOrders
            .filter(
              (entry) =>
                entry.status !== 'cancelled' && entry.status !== 'canceled',
            )
            .map((entry) => entry.id);
          if (ids.includes(order.id)) {
            orderIds = Array.from(new Set(ids)).sort((left, right) => left - right);
          }
        } catch {
          // The newest order alone is still a valid table ticket; printing
          // must not be blocked by an extra table-list request.
        }
      }
      jobs.push(
        makePrintJob({
          userId,
          kind: 'table',
          destination: 'caisse',
          documentType: 'ticket_table',
          label: `Ticket de table — ${labelForOrder(order)}`,
          request: { type: 'table', order_ids: orderIds },
          localOrderId: item.localId,
          orderId: order.id,
        }),
      );
      await addPrintJobs(jobs);
    },
    [addPrintJobs, client, store, userId],
  );

  const acknowledgeComplement = useCallback(
    async (item: QueuedOrder, batch: Preparation) => {
      const orderId = item.snapshot.orderId ?? batch.order_id;
      const cache = await store.loadOrders();
      if (cache) {
        const orders = cache.orders.map((order) =>
          order.id === orderId
            ? {
                ...order,
                preparations: [
                  ...(order.preparations ?? []).filter(
                    (entry) => entry.id !== batch.id,
                  ),
                  batch,
                ],
              }
            : order,
        );
        await store.saveOrders({
          orders,
          syncedAt: new Date().toISOString(),
        });
      }

      const jobs: PrintJob[] = [];
      if (batch.print_key) {
        jobs.push(
          makePrintJob({
            userId,
            kind: 'preparation',
            destination: 'cuisine',
            documentType: 'bon_cuisine',
            label: `Commande #${orderId} — complément cuisine`,
            request: {
              type: 'preparation',
              id: batch.id,
              key: batch.print_key,
            },
            localOrderId: item.localId,
            orderId,
          }),
        );
        jobs.push(
          makePrintJob({
            userId,
            kind: 'preparation',
            destination: 'caisse',
            documentType: 'ticket_client',
            label: `Commande #${orderId} — ticket caisse`,
            request: {
              type: 'preparation',
              id: batch.id,
              key: batch.print_key,
            },
            localOrderId: item.localId,
            orderId,
          }),
        );
      } else {
        jobs.push(
          makePrintJob({
            userId,
            kind: 'preparation',
            destination: 'cuisine',
            documentType: 'bon_cuisine',
            label: `Commande #${orderId} — complément (clé manquante)`,
            localOrderId: item.localId,
            orderId,
          }),
        );
      }
      await addPrintJobs(jobs);
    },
    [addPrintJobs, store, userId],
  );

  const replaceQueueItem = useCallback(
    async (localId: string, change: (item: QueuedOrder) => QueuedOrder) => {
      const current = await store.loadQueue();
      const next = current.map((item) =>
        item.localId === localId ? change(item) : item,
      );
      await publishQueue(next);
    },
    [publishQueue, store],
  );

  const attemptQueueItem = useCallback(
    async (item: QueuedOrder): Promise<SubmitOutcome> => {
      const current = await store.loadQueue();
      const stored = current.find((entry) => entry.localId === item.localId);
      if (!stored) {
        return {
          status: 'queued',
          localId: item.localId,
          message: 'Cette commande est déjà confirmée par le serveur.',
          authRequired: false,
          network: false,
        };
      }
      const attempt: QueuedOrder = {
        ...stored,
        attempts: stored.attempts + 1,
        updatedAt: new Date().toISOString(),
      };
      await replaceQueueItem(item.localId, (_entry) => attempt);
      try {
        if (stored.snapshot.kind === 'complement') {
          const orderId = stored.snapshot.orderId;
          if (!orderId) throw new Error('Commande d’origine manquante.');
          const batch = await createComplement(client, orderId, stored.payload);
          await acknowledgeComplement(attempt, batch);
          await publishQueue(
            removeQueueItem(await store.loadQueue(), item.localId),
          );
          return {
            status: 'confirmed',
            localId: item.localId,
            orderId,
            complement: batch,
          };
        }
        const order = await createOrder(client, stored.payload);
        await acknowledgeOrder(attempt, order);
        await publishQueue(
          removeQueueItem(await store.loadQueue(), item.localId),
        );
        return {
          status: 'confirmed',
          localId: item.localId,
          orderId: order.id,
          order,
        };
      } catch (error) {
        if (error instanceof ApiError) {
          const decision = classifyApiFailure(
            error.status,
            Boolean(error.network),
          );
          if (decision.retry) {
            const message =
              error.status === 401
                ? 'Session expirée : reconnectez-vous. La demande reste conservée.'
                : error.status === 403
                  ? error.message ||
                    'Accès refusé. La demande reste conservée pour vérification.'
                  : error.network
                    ? 'Serveur injoignable. La demande est conservée et sera renvoyée avec la même référence, sans doublon.'
                    : error.message;
            await replaceQueueItem(item.localId, (entry) => ({
              ...entry,
              status: decision.uncertain ? 'uncertain' : entry.status,
              updatedAt: new Date().toISOString(),
              lastError: message,
            }));
            return {
              status: 'queued',
              localId: item.localId,
              message,
              authRequired: decision.authRequired,
              network: Boolean(error.network),
            };
          }
          const message = error.message || 'Commande refusée par le serveur.';
          await replaceQueueItem(item.localId, (entry) => ({
            ...entry,
            status: 'rejected',
            updatedAt: new Date().toISOString(),
            lastError: message,
          }));
          return { status: 'rejected', localId: item.localId, message };
        }
        const message =
          error instanceof Error
            ? error.message
            : 'Envoi interrompu. La demande reste conservée.';
        await replaceQueueItem(item.localId, (entry) => ({
          ...entry,
          status: 'uncertain',
          updatedAt: new Date().toISOString(),
          lastError: message,
        }));
        return {
          status: 'queued',
          localId: item.localId,
          message,
          authRequired: false,
          network: false,
        };
      }
    },
    [
      acknowledgeComplement,
      acknowledgeOrder,
      client,
      publishQueue,
      replaceQueueItem,
      store,
    ],
  );

  const syncNow = useCallback(async (): Promise<void> => {
    if (syncLock.current) return;
    syncLock.current = true;
    if (mounted.current) {
      setSyncing(true);
      setLastError(null);
    }
    let confirmed = false;
    try {
      const stored = await store.loadQueue();
      for (const item of retryableQueue(stored)) {
        if (mounted.current) setQueue(stored);
        const outcome = await attemptQueueItem(item);
        if (outcome.status === 'confirmed') {
          confirmed = true;
          setOnline(true);
          continue;
        }
        if (outcome.status === 'rejected') {
          setOnline(true);
          continue;
        }
        // Network, rate-limit or auth failure: stop this pass. A later
        // foreground/reconnect/manual action will retry the same request key.
        setOnline(!outcome.network);
        break;
      }
      const refreshed = await store.loadQueue();
      await publishQueue(refreshed);
      if (mounted.current) setLastSyncAt(new Date().toISOString());
    } catch (error) {
      setOnline(false);
      if (mounted.current) {
        setLastError(
          error instanceof Error
            ? error.message
            : 'Synchronisation impossible pour le moment.',
        );
      }
    } finally {
      syncLock.current = false;
      if (mounted.current) setSyncing(false);
    }
    if (confirmed) void runPrintQueue();
  }, [attemptQueueItem, publishQueue, runPrintQueue, store]);

  const submitOrder = useCallback<SyncContextValue['submitOrder']>(
    async ({ payload, snapshot }) => {
      const stored = await store.loadQueue();
      if (stored.some((entry) => entry.localId === payload.cle_idempotence)) {
        return {
          status: 'queued',
          localId: payload.cle_idempotence,
          message: 'Cette demande est déjà dans la file locale.',
          authRequired: false,
          network: false,
        };
      }
      const now = new Date().toISOString();
      const item: QueuedOrder = {
        localId: payload.cle_idempotence,
        createdAt: now,
        updatedAt: now,
        status: 'pending',
        attempts: 0,
        payload,
        snapshot,
      };
      await publishQueue(addQueueItem(stored, item));
      const outcome = await attemptQueueItem(item);
      const refreshed = await store.loadQueue();
      await publishQueue(refreshed);
      if (outcome.status === 'confirmed') {
        setOnline(true);
        void runPrintQueue();
      } else if (outcome.status === 'queued') {
        setOnline(!outcome.network);
      }
      return outcome;
    },
    [attemptQueueItem, publishQueue, runPrintQueue, store],
  );

  const retryQueueItem = useCallback(
    async (localId: string) => {
      await replaceQueueItem(localId, (entry) => ({
        ...entry,
        status: 'pending',
        lastError: null,
        updatedAt: new Date().toISOString(),
      }));
      await syncNow();
    },
    [replaceQueueItem, syncNow],
  );

  const savePrinters = useCallback(
    async (config: PrintersConfig) => {
      const normalized = normalizePrinters(config);
      printersRef.current = normalized;
      setPrinters(normalized);
      await store.savePrinters(normalized);
    },
    [store],
  );

  const testPrinter = useCallback(
    async (
      destination: 'caisse' | 'cuisine',
      config?: PrintersConfig['caisse'],
    ) => {
      if (config) {
        const next = {
          ...printersRef.current,
          [destination]: normalizePrinter(config),
        };
        printersRef.current = next;
        if (mounted.current) setPrinters(next);
        await store.savePrinters(next);
      }
      const printer = normalizePrinter(printersRef.current[destination]);
      if (!printer.enabled || !printer.host) {
        throw new Error(
          `Renseignez et activez l’imprimante ${
            destination === 'caisse' ? 'caisse' : 'cuisine'
          } avant le test.`,
        );
      }
      const job = makePrintJob({
        userId,
        destination,
        kind: 'test',
        label: `Test ${destination === 'caisse' ? 'caisse' : 'cuisine'}`,
        test: true,
      });
      await publishJobs([job, ...jobsRef.current]);
      await runPrintQueue();
      return jobsRef.current.find((entry) => entry.id === job.id) ?? job;
    },
    [publishJobs, runPrintQueue, store, userId],
  );

  const retryPrintJob = useCallback(
    async (jobId: string) => {
      const job = jobsRef.current.find((entry) => entry.id === jobId);
      if (!job) return;
      if (job.state !== 'failed' && job.state !== 'skipped') {
        throw new Error(
          'Seul un envoi certainement interrompu avant impression peut être relancé. Pour un envoi incertain, contrôlez le papier puis demandez un duplicata.',
        );
      }
      await updateJob({
        ...job,
        state: 'pending',
        error: null,
        updatedAt: new Date().toISOString(),
      });
      await runPrintQueue();
    },
    [runPrintQueue, updateJob],
  );

  const reprintJob = useCallback(
    async (jobId: string) => {
      const source = jobsRef.current.find((entry) => entry.id === jobId);
      if (!source) return;
      const copy = makePrintJob({
        userId,
        destination: source.destination,
        kind: source.kind,
        documentType: source.documentType,
        label: source.label,
        request: source.request,
        localOrderId: source.localOrderId,
        orderId: source.orderId,
        test: source.test,
        duplicate: !source.test,
      });
      await publishJobs([copy, ...jobsRef.current]);
      await runPrintQueue();
    },
    [publishJobs, runPrintQueue, userId],
  );

  const refreshPrintJobs = useCallback(async () => {
    const jobs = await store.loadPrintJobs();
    jobsRef.current = jobs;
    if (mounted.current) setPrintJobs(jobs);
  }, [store]);

  const printTableTicket = useCallback(
    async (order: Order): Promise<PrintJob> => {
      let orderIds = [order.id];
      if (order.type === 'sur_place' && order.table_id) {
        try {
          const tableOrders = await fetchOrdersForTable(client, order.table_id);
          const ids = tableOrders
            .filter(
              (entry) =>
                entry.status !== 'cancelled' && entry.status !== 'canceled',
            )
            .map((entry) => entry.id);
          if (ids.includes(order.id)) {
            orderIds = Array.from(new Set(ids)).sort((left, right) => left - right);
          }
        } catch {
          // The single order remains a valid table ticket when the extra
          // table-list request fails.
        }
      }
      const job = makePrintJob({
        userId,
        kind: 'table',
        destination: 'caisse',
        documentType: 'ticket_table',
        label: `Ticket de table — ${labelForOrder(order)}`,
        request: { type: 'table', order_ids: orderIds },
        orderId: order.id,
      });
      await publishJobs([job, ...jobsRef.current]);
      await runPrintQueue();
      return jobsRef.current.find((entry) => entry.id === job.id) ?? job;
    },
    [client, publishJobs, runPrintQueue, userId],
  );

  const reportOnline = useCallback((next: boolean) => {
    setOnline(next);
  }, []);

  const clearError = useCallback(() => setLastError(null), []);

  useEffect(() => {
    mounted.current = true;
    let cancelled = false;
    const load = async () => {
      const [storedPrinters, storedJobs, storedQueue] = await Promise.all([
        store.loadPrinters(),
        store.loadPrintJobs(),
        store.loadQueue(),
      ]);
      if (cancelled) return;
      const normalized = normalizePrinters(storedPrinters);
      printersRef.current = normalized;
      setPrinters(normalized);
      const recovered = storedJobs.map((job) =>
        job.state === 'sending'
          ? {
              ...job,
              state: 'uncertain' as const,
              updatedAt: new Date().toISOString(),
              error:
                'Envoi interrompu (application fermée). Contrôlez le papier avant un duplicata.',
            }
          : job,
      );
      jobsRef.current = recovered;
      setPrintJobs(recovered);
      await store.savePrintJobs(recovered);
      await publishQueue(storedQueue);
      void runPrintQueue();
    };
    load().catch(() => undefined);
    return () => {
      cancelled = true;
    };
  }, [publishQueue, runPrintQueue, store]);

  useEffect(() => {
    const unsubscribe = NetInfo.addEventListener((network) => {
      const reachable = network.isConnected !== false;
      setOnline(reachable);
      if (reachable) {
        void syncNow();
        void runPrintQueue();
      }
    });
    NetInfo.fetch()
      .then((network) => setOnline(network.isConnected !== false))
      .catch(() => setOnline(null));
    return () => unsubscribe();
  }, [runPrintQueue, syncNow]);

  useEffect(() => {
    const subscription = AppState.addEventListener(
      'change',
      (nextState: AppStateStatus) => {
        if (nextState === 'active') {
          void syncNow();
          void runPrintQueue();
        }
      },
    );
    return () => subscription.remove();
  }, [runPrintQueue, syncNow]);

  const pendingPrintCount = useMemo(
    () =>
      printJobs.filter(
        (job) => job.state === 'pending' || job.state === 'sending',
      ).length,
    [printJobs],
  );

  const value = useMemo<SyncContextValue>(
    () => ({
      online,
      queue,
      printJobs,
      printers,
      syncing,
      printing,
      lastSyncAt,
      lastError,
      pendingPrintCount,
      submitOrder,
      syncNow,
      retryQueueItem,
      savePrinters,
      testPrinter,
      retryPrintJob,
      reprintJob,
      printTableTicket,
      refreshPrintJobs,
      reportOnline,
      clearError,
    }),
    [
      online,
      queue,
      printJobs,
      printers,
      syncing,
      printing,
      lastSyncAt,
      lastError,
      pendingPrintCount,
      submitOrder,
      syncNow,
      retryQueueItem,
      savePrinters,
      testPrinter,
      retryPrintJob,
      reprintJob,
      printTableTicket,
      refreshPrintJobs,
      reportOnline,
      clearError,
    ],
  );

  return <SyncContext.Provider value={value}>{children}</SyncContext.Provider>;
}

export function useSync(): SyncContextValue {
  const value = useContext(SyncContext);
  if (!value) throw new Error('useSync must be used inside SyncProvider');
  return value;
}

export { createRequestKey };
