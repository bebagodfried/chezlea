import type { PrintJob, QueuedOrder } from '../src/types';
import {
  addPrintJobs,
  addQueueItem,
  classifyApiFailure,
  patchQueueItem,
  removeQueueItem,
  retryableQueue,
  supersedeRejectedComplements,
} from '../src/offline/queue';

function queuedOrder(localId: string, status: QueuedOrder['status']): QueuedOrder {
  return {
    localId,
    createdAt: '2026-01-01T10:00:00.000Z',
    updatedAt: '2026-01-01T10:00:00.000Z',
    status,
    attempts: 0,
    payload: {
      cle_idempotence: localId,
      type: 'sur_place',
      table_id: 1,
      commentaire: null,
      items: [{ article_id: 1, quantity: 1, commentaire: null }],
    },
    snapshot: {
      kind: 'order',
      tableId: 1,
      tableLabel: 'Table 1',
      type: 'sur_place',
      commentaire: null,
      total: 1000,
      items: [],
    },
  };
}

function queuedComplement(
  localId: string,
  status: QueuedOrder['status'],
  orderId: number,
): QueuedOrder {
  const base = queuedOrder(localId, status);
  return {
    ...base,
    snapshot: { ...base.snapshot, kind: 'complement', orderId },
  };
}

function printJob(id: string, sourceKey: string, duplicate = false): PrintJob {
  return {
    id,
    sourceKey,
    createdAt: '2026-01-01T10:00:00.000Z',
    updatedAt: '2026-01-01T10:00:00.000Z',
    userId: 1,
    kind: 'preparation',
    destination: 'cuisine',
    label: id,
    state: 'pending',
    attempts: 0,
    duplicate,
  };
}

describe('durable order queue', () => {
  it('never adds the same local id twice', () => {
    const item = queuedOrder('key-1', 'pending');
    expect(addQueueItem([item], item)).toHaveLength(1);
  });

  it('keeps rejected orders out of automatic retries but keeps them stored', () => {
    const queue = [
      queuedOrder('ok', 'pending'),
      queuedOrder('bad', 'rejected'),
      queuedOrder('maybe', 'uncertain'),
    ];
    expect(retryableQueue(queue).map((entry) => entry.localId)).toEqual([
      'ok',
      'maybe',
    ]);
  });

  it('removes only the acknowledged request', () => {
    const queue = [queuedOrder('a', 'pending'), queuedOrder('b', 'pending')];
    expect(removeQueueItem(queue, 'a').map((entry) => entry.localId)).toEqual([
      'b',
    ]);
  });

  it('patches without changing the idempotency key', () => {
    const [patched] = patchQueueItem(
      [queuedOrder('a', 'pending')],
      'a',
      { status: 'uncertain', attempts: 2 },
    );
    expect(patched.localId).toBe('a');
    expect(patched.status).toBe('uncertain');
    expect(patched.attempts).toBe(2);
  });

  it('supersedes a rejected complement only for the same order', () => {
    const queue = [
      queuedComplement('rejected-7', 'rejected', 7),
      queuedComplement('pending-7', 'pending', 7),
      queuedComplement('rejected-8', 'rejected', 8),
      queuedOrder('rejected-order', 'rejected'),
    ];
    expect(
      supersedeRejectedComplements(queue, 'complement', 7).map(
        (entry) => entry.localId,
      ),
    ).toEqual(['pending-7', 'rejected-8', 'rejected-order']);
  });

  it('never supersedes standalone rejected orders', () => {
    const queue = [
      queuedOrder('rejected-a', 'rejected'),
      queuedOrder('rejected-b', 'rejected'),
    ];
    expect(supersedeRejectedComplements(queue, 'order')).toBe(queue);
  });
});

describe('classifyApiFailure', () => {
  it('treats network and server failures as uncertain retries', () => {
    expect(classifyApiFailure(undefined, true)).toEqual({
      retry: true,
      uncertain: true,
      authRequired: false,
    });
    expect(classifyApiFailure(500, false)).toEqual({
      retry: true,
      uncertain: true,
      authRequired: false,
    });
    expect(classifyApiFailure(429, false).retry).toBe(true);
  });

  it('asks for a new session on 401', () => {
    expect(classifyApiFailure(401, false)).toEqual({
      retry: true,
      uncertain: false,
      authRequired: true,
    });
  });

  it('treats business 4xx as definitive rejections', () => {
    expect(classifyApiFailure(422, false)).toEqual({
      retry: false,
      uncertain: false,
      authRequired: false,
    });
  });
});

describe('print job ledger deduplication', () => {
  it('skips a document that was already enqueued', () => {
    const existing = [printJob('job-1', 'order:1:cuisine')];
    const next = addPrintJobs(existing, [printJob('job-2', 'order:1:cuisine')]);
    expect(next).toBe(existing);
  });

  it('allows an explicit duplicate', () => {
    const existing = [printJob('job-1', 'order:1:cuisine')];
    const next = addPrintJobs(existing, [
      printJob('job-2', 'order:1:cuisine', true),
    ]);
    expect(next.map((entry) => entry.id)).toEqual(['job-2', 'job-1']);
  });
});
