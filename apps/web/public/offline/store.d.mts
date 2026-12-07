import type { QueuedOrder } from "../../lib/client-order-store";
import type {
  SubmitOrderInput,
  SubmitOrderResult,
} from "../../app/actions/orders";
export type OfflineProfile = { id: number; name: string };
export type OfflineSnapshot = {
  user: OfflineProfile;
  catalog: import("../../lib/ordering").CatalogData;
  preparedAt: string;
};
export type OfflineEntry = Omit<QueuedOrder, "status"> & {
  status: "queued" | "acknowledged";
  serverOrderId?: number;
  printHref?: string | null;
};
export function createOfflineStore(storage: Storage): {
  entries(): OfflineEntry[];
  pending(ownerId: number): QueuedOrder[];
  enqueue(order: QueuedOrder & { ownerId: number }): void;
  update(id: string, ownerId: number, patch: Partial<QueuedOrder>): void;
  acknowledge(
    id: string,
    ownerId: number,
    result: { orderId: number; printHref?: string },
  ): void;
  claim(id: string, ownerId: number): void;
  remove(id: string, ownerId: number): void;
  profile(): OfflineProfile | null;
  clearProfile(): void;
  prepare(snapshot: OfflineSnapshot): void;
  snapshot(ownerId: number): OfflineSnapshot | null;
  draft(ownerId: number): unknown;
  saveDraft(ownerId: number, draft: unknown): void;
  clearDraft(ownerId: number): void;
};
export function syncPending(
  store: ReturnType<typeof createOfflineStore>,
  ownerId: number,
  send: (input: SubmitOrderInput) => Promise<SubmitOrderResult>,
  retryRejected?: boolean,
): Promise<{ offline: boolean; denied?: boolean }>;
export function orderPayload(order: QueuedOrder): SubmitOrderInput;
