import assert from "node:assert/strict";
import { beforeEach, test } from "node:test";
import {
  claimQueuedOrder,
  clearSelectedTableId,
  enqueueOrder,
  flushQueuedOrders,
  readOrdersCache,
  readQueue,
  readSelectedTableId,
  readUnassignedQueue,
  writeOrdersCache,
  writeSelectedTableId,
} from "./client-order-store.ts";

const records = new Map();
globalThis.window = { dispatchEvent: () => {} };
globalThis.localStorage = {
  get length() {
    return records.size;
  },
  key: (index) => [...records.keys()][index] ?? null,
  getItem: (key) => records.get(key) ?? null,
  setItem: (key, value) => records.set(key, value),
  removeItem: (key) => records.delete(key),
};
beforeEach(() => records.clear());

test("the selected table can be discarded without touching the cart queue", () => {
  writeSelectedTableId(12);
  assert.equal(readSelectedTableId(), 12);
  clearSelectedTableId();
  assert.equal(readSelectedTableId(), null);
  assert.deepEqual(readQueue(1), []);
});

const order = (id = "one", ownerId = 1) => ({
  ownerId,
  localId: id,
  createdAt: "2026-12-05",
  tableId: null,
  tableLabel: null,
  type: "a_emporter",
  commentaire: null,
  status: "queued",
  total: 500,
  items: [{ id: 1, article_id: 2, name: "Canette", quantity: 1, price: 500 }],
});
test("a rejected order stays in storage with its exact payload and error until explicit retry", async () => {
  enqueueOrder(order());
  await flushQueuedOrders(1, async () => ({
    ok: false,
    message: "Stock insuffisant",
    reason: "validation",
  }));
  assert.equal(readQueue(1)[0].lastError, "Stock insuffisant");
  assert.deepEqual(readQueue(1)[0].items, order().items);
  let calls = 0;
  await flushQueuedOrders(1, async () => {
    calls++;
    return { ok: true, queued: false, orderId: 10 };
  });
  assert.equal(calls, 0);
  await flushQueuedOrders(
    1,
    async (input) => {
      assert.equal(input.cle_idempotence, "one");
      assert.equal(input.owner_id, 1);
      return { ok: true, queued: false, orderId: 10 };
    },
    true,
  );
  assert.deepEqual(readQueue(1), []);
});
test("network errors retain all orders and retry automatically with the same idempotence key", async () => {
  enqueueOrder(order("one"));
  enqueueOrder(order("two"));
  await flushQueuedOrders(1, async () => ({
    ok: true,
    queued: true,
    message: "API indisponible",
  }));
  assert.equal(readQueue(1).length, 2);
  const seen = [];
  await flushQueuedOrders(1, async (input) => {
    seen.push(input.cle_idempotence);
    return { ok: true, queued: false, orderId: 10 };
  });
  assert.deepEqual(seen, ["one", "two"]);
  assert.equal(readQueue(1).length, 0);
});
test("a thrown request and an expired session never delete pending orders", async () => {
  enqueueOrder(order("one"));
  enqueueOrder(order("two"));
  await flushQueuedOrders(1, async () => {
    throw new Error("Network");
  });
  assert.equal(readQueue(1).length, 2);
  await flushQueuedOrders(1, async () => ({
    ok: false,
    message: "Reconnectez-vous",
    reason: "auth",
  }));
  assert.equal(readQueue(1).length, 2);
  assert.equal(readQueue(1)[0].lastError, "Reconnectez-vous");
});
test("another user cannot send or lose somebody elses queued orders or cached tickets", async () => {
  enqueueOrder(order("first", 1));
  enqueueOrder(order("second", 2));
  await flushQueuedOrders(2, async (input) => {
    assert.equal(input.cle_idempotence, "second");
    return { ok: true, queued: false, orderId: 10 };
  });
  assert.equal(readQueue(1)[0].localId, "first");
  assert.deepEqual(readQueue(2), []);
  writeOrdersCache(1, [{ id: 123 }]);
  assert.deepEqual(readOrdersCache(2), []);
  assert.deepEqual(readOrdersCache(1), [{ id: 123 }]);
});
test("legacy queues require explicit ownership confirmation and an already owned order cannot be claimed", async () => {
  const legacy = order("legacy");
  delete legacy.ownerId;
  localStorage.setItem(
    "chezlea_order_queue",
    JSON.stringify([legacy, order("owned", 2)]),
  );
  let calls = 0;
  await flushQueuedOrders(1, async () => {
    calls++;
    return { ok: true, queued: false, orderId: 1 };
  });
  assert.equal(calls, 0);
  assert.equal(readUnassignedQueue().length, 1);
  claimQueuedOrder("owned", 1);
  assert.equal(readQueue(2).length, 1);
  claimQueuedOrder("legacy", 1);
  assert.equal(readUnassignedQueue().length, 0);
  assert.equal(readQueue(1)[0].localId, "legacy");
});
test("failure of one order does not erase another order successfully delivered", async () => {
  enqueueOrder(order("good"));
  enqueueOrder(order("bad"));
  await flushQueuedOrders(1, async (input) =>
    input.cle_idempotence === "bad"
      ? { ok: false, message: "Article indisponible", reason: "validation" }
      : { ok: true, queued: false, orderId: 11 },
  );
  assert.equal(readQueue(1).length, 1);
  assert.equal(readQueue(1)[0].localId, "bad");
});

test("an offline complement retains its target order and line comments on every retry", async () => {
  const complement = {
    ...order("complement"),
    orderId: 42,
    items: [{ ...order().items[0], commentaire: "Sans piment" }],
  };
  enqueueOrder(complement);
  await flushQueuedOrders(1, async (input) => {
    assert.equal(input.order_id, 42);
    assert.equal(input.items[0].commentaire, "Sans piment");
    return { ok: true, queued: true, message: "API indisponible" };
  });
  assert.equal(readQueue(1)[0].orderId, 42);
  await flushQueuedOrders(1, async (input) => {
    assert.equal(input.order_id, 42);
    assert.equal(input.cle_idempotence, "complement");
    assert.equal(input.items[0].commentaire, "Sans piment");
    return { ok: true, queued: false, orderId: 42 };
  });
  assert.equal(readQueue(1).length, 0);
});
