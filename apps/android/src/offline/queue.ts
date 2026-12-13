import type { PrintJob, QueueKind, QueuedOrder } from '../types';

/**
 * Pure queue helpers. Keeping these outside React makes the durable behaviour
 * (no duplicate request, stable idempotency key, explicit retry) testable.
 */
export function addQueueItem(
  queue: QueuedOrder[],
  item: QueuedOrder,
): QueuedOrder[] {
  if (queue.some((entry) => entry.localId === item.localId)) return queue;
  return [...queue, item];
}

export function removeQueueItem(
  queue: QueuedOrder[],
  localId: string,
): QueuedOrder[] {
  return queue.filter((entry) => entry.localId !== localId);
}

export function patchQueueItem(
  queue: QueuedOrder[],
  localId: string,
  patch: Partial<QueuedOrder>,
): QueuedOrder[] {
  return queue.map((entry) =>
    entry.localId === localId
      ? { ...entry, ...patch, localId: entry.localId }
      : entry,
  );
}

/** Requests that still need to reach the API, in creation order. */
export function retryableQueue(queue: QueuedOrder[]): QueuedOrder[] {
  return queue.filter((entry) => entry.status !== 'rejected');
}

/**
 * A corrected complement for the same order replaces an earlier rejected one.
 *
 * Rejected requests are kept as a record, but retrying the old payload after
 * the corrected complement succeeded could silently re-add unwanted lines.
 * Only complements are superseded: a new order has no stable target to match.
 */
export function supersedeRejectedComplements(
  queue: QueuedOrder[],
  kind: QueueKind,
  orderId?: number,
): QueuedOrder[] {
  if (kind !== 'complement' || !orderId) return queue;
  return queue.filter(
    (entry) =>
      !(
        entry.status === 'rejected' &&
        entry.snapshot.kind === 'complement' &&
        entry.snapshot.orderId === orderId
      ),
  );
}

export type ApiFailureDecision = {
  /** Retry later with the same idempotency key, or keep it as rejected. */
  retry: boolean;
  /** Some bytes may have produced a server-side order (uncertain outcome). */
  uncertain: boolean;
  /** The user must sign in again before retrying. */
  authRequired: boolean;
};

/**
 * Mirrors the API contract: transport/5xx/429 are uncertain and retried with
 * the same key; 401/403 keep the request but ask for a new session; all other
 * 4xx are definitive business rejections that require a correction.
 */
export function classifyApiFailure(
  status: number | undefined,
  network: boolean,
): ApiFailureDecision {
  if (network || (status ?? 0) >= 500 || status === 429) {
    return { retry: true, uncertain: true, authRequired: false };
  }
  if (status === 401) {
    return { retry: true, uncertain: false, authRequired: true };
  }
  if (status === 403) {
    return { retry: true, uncertain: false, authRequired: false };
  }
  return { retry: false, uncertain: false, authRequired: false };
}

/**
 * Print jobs are deduplicated by source document so a retried API request or a
 * remounted screen never enqueues the same paper twice. Explicit duplicates
 * always pass through.
 */
export function addPrintJobs(
  existing: PrintJob[],
  incoming: PrintJob[],
): PrintJob[] {
  const created = incoming.filter((job) => {
    if (job.duplicate) return true;
    return !existing.some(
      (entry) => entry.sourceKey === job.sourceKey && !entry.duplicate,
    );
  });
  return created.length ? [...created, ...existing] : existing;
}
