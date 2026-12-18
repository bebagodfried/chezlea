import assert from "node:assert/strict";
import { test } from "node:test";
import { createOfflineStore, syncPending } from "../public/offline/store.mjs";
import { createOfflineApi } from "./offline-api.ts";
import { submitOrderRequest } from "./order-transport.ts";

function memory() {
  const values = new Map();
  return {
    get length() {
      return values.size;
    },
    key: (i) => [...values.keys()][i],
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, value),
    removeItem: (key) => values.delete(key),
  };
}
const order = (id = "01234567-89ab-4cde-8fab-0123456789ab", ownerId = 7) => ({
  localId: id,
  ownerId,
  createdAt: "2026-12-07T10:00:00Z",
  status: "queued",
  type: "sur_place",
  tableId: 1,
  commentaire: "Sans glace",
  total: 1000,
  items: [
    {
      article_id: 1,
      quantity: 2,
      price: 500,
      name: "Canette",
      commentaire: "Froide",
    },
  ],
});
test("local orders survive a new store instance and remain scoped to the owner", () => {
  const storage = memory(),
    first = createOfflineStore(storage);
  first.enqueue(order());
  first.enqueue(order("11234567-89ab-4cde-8fab-0123456789ab", 8));
  const restarted = createOfflineStore(storage);
  assert.equal(restarted.pending(7).length, 1);
  assert.equal(restarted.pending(8).length, 1);
  restarted.enqueue(order());
  assert.equal(restarted.entries().length, 2);
});
test("concurrent store instances preserve each other's records", () => {
  const storage = memory(),
    a = createOfflineStore(storage),
    b = createOfflineStore(storage);
  a.enqueue(order());
  b.enqueue(order("11234567-89ab-4cde-8fab-0123456789ab"));
  a.update(order().localId, 7, { lastError: "Réseau" });
  assert.equal(b.pending(7).length, 2);
});
test("legacy queues migrate without discarding unassigned requests", () => {
  const storage = memory();
  storage.setItem(
    "chezlea_order_queue",
    JSON.stringify([order(), { ...order("legacy"), ownerId: undefined }]),
  );
  const store = createOfflineStore(storage);
  assert.equal(store.entries().length, 2);
  assert.equal(store.pending(7).length, 1);
  store.claim("legacy", 7);
  assert.equal(store.pending(7).length, 2);
  assert.equal(storage.getItem("chezlea_order_queue"), null);
});
test("quota failures do not erase the legacy queue or an existing request", () => {
  const storage = memory();
  storage.setItem("chezlea_order_queue", JSON.stringify([order()]));
  storage.setItem = () => {
    throw new Error("Quota exceeded");
  };
  assert.throws(() => createOfflineStore(storage).entries(), /Quota/);
  assert.ok(storage.getItem("chezlea_order_queue"));
});
test("a response lost after acceptance is retried with the same key and creates one order", async () => {
  const storage = memory(),
    store = createOfflineStore(storage),
    accepted = new Map(),
    calls = [];
  store.enqueue(order());
  const send = async (input) => {
    calls.push(input);
    accepted.set(
      input.cle_idempotence,
      accepted.get(input.cle_idempotence) ?? 42,
    );
    if (calls.length === 1) throw new Error("Connection lost after commit");
    return {
      ok: true,
      queued: false,
      orderId: accepted.get(input.cle_idempotence),
    };
  };
  assert.equal((await syncPending(store, 7, send)).offline, true);
  assert.equal(store.pending(7).length, 1);
  await syncPending(createOfflineStore(storage), 7, send);
  assert.equal(store.pending(7).length, 0);
  assert.equal(accepted.size, 1);
  assert.deepEqual(calls[0], calls[1]);
  assert.equal(store.entries()[0].serverOrderId, 42);
});
test("business rejections remain visible and are not automatically retried", async () => {
  const store = createOfflineStore(memory());
  store.enqueue(order());
  let calls = 0;
  const send = async () => {
    calls++;
    return { ok: false, reason: "validation", message: "Stock insuffisant" };
  };
  await syncPending(store, 7, send);
  await syncPending(store, 7, send);
  assert.equal(calls, 1);
  assert.equal(store.pending(7)[0].lastError, "Stock insuffisant");
  await syncPending(store, 7, send, true);
  assert.equal(calls, 2);
});
test("an occupied table drops its queued request instead of keeping it for retry", async () => {
  const store = createOfflineStore(memory());
  store.enqueue(order());
  let calls = 0;
  const result = await syncPending(store, 7, async () => {
    calls++;
    return {
      ok: false,
      reason: "table_unavailable",
      message: "Cette table est déjà occupée.",
    };
  });
  assert.equal(calls, 1);
  assert.equal(result.offline, false);
  assert.deepEqual(store.pending(7), []);
  await syncPending(store, 7, async () => {
    calls++;
    return { ok: true, queued: false, orderId: 43 };
  });
  assert.equal(calls, 1);
});

test("authentication failures stop a flush and never touch another owner's queue", async () => {
  const store = createOfflineStore(memory());
  store.enqueue(order());
  store.enqueue(order("second"));
  store.enqueue(order("other", 8));
  let calls = 0;
  const result = await syncPending(store, 7, async () => {
    calls++;
    return { ok: false, reason: "auth", message: "Session expirée" };
  });
  assert.equal(result.denied, true);
  assert.equal(calls, 1);
  assert.equal(store.pending(8)[0].attempts, undefined);
});
const user = {
  id: 7,
  active: true,
  roles: ["serveur"],
  firstname: "Serveur",
  lastname: "Test",
  username: "serveur",
};
const catalog = { articles: [{ id: 1 }], families: [], tables: [] };
function api(
  session = { kind: "authenticated", user, token: "test-only" },
  submit = async () => ({ ok: true, queued: false, orderId: 42 }),
) {
  return createOfflineApi({
    session: async () => session,
    catalog: async () => catalog,
    submit,
  });
}
const request = (patch = {}, headers = {}) =>
  new Request("https://restaurant.example/mobile/orders", {
    method: "POST",
    headers: {
      Origin: "https://restaurant.example",
      "Content-Type": "application/json",
      "X-ChezLea-Offline": "1",
      ...headers,
    },
    body: JSON.stringify({
      owner_id: 7,
      cle_idempotence: order().localId,
      type: "sur_place",
      table_id: 1,
      items: order().items,
      ...patch,
    }),
  });
test("public Host and proxy scheme are used when Next.js supplies an internal request URL", async () => {
  const proxied = new Request("http://localhost:3000/mobile/orders", {
    method: "POST",
    headers: {
      Origin: "https://restaurant.example",
      Host: "restaurant.example",
      "X-Forwarded-Proto": "https",
      "Content-Type": "application/json",
      "X-ChezLea-Offline": "1",
    },
    body: JSON.stringify({
      owner_id: 7,
      cle_idempotence: order().localId,
      type: "sur_place",
      table_id: 1,
      items: order().items,
    }),
  });
  assert.equal((await api().submit(proxied)).status, 200);
});
test("bootstrap exposes a server profile and catalogue, never bearer credentials", async () => {
  const response = await api().bootstrap();
  assert.equal(response.status, 200);
  assert.match(response.headers.get("cache-control"), /no-store/);
  const body = await response.json();
  assert.equal(body.user.id, 7);
  assert.equal(JSON.stringify(body).includes("test-only"), false);
});
test("inactive users and every non-server role are refused", async () => {
  for (const role of ["admin", "caissier", "superviseur", "cuisine"]) {
    assert.equal(
      (
        await api({
          kind: "authenticated",
          token: "test-only",
          user: { ...user, roles: [role] },
        }).bootstrap()
      ).status,
      403,
    );
  }
  assert.equal(
    (
      await api({
        kind: "authenticated",
        token: "test-only",
        user: { ...user, active: false },
      }).bootstrap()
    ).status,
    403,
  );
});
test("API outages are distinct from expired sessions", async () => {
  assert.equal(
    (await api({ kind: "error", message: "offline" }).bootstrap()).status,
    503,
  );
  assert.equal((await api({ kind: "expired" }).bootstrap()).status, 401);
});
test("cross-origin requests, owner swaps and invalid quantities cannot reach submission", async () => {
  let calls = 0;
  const handler = api(undefined, async () => {
    calls++;
    return { ok: true, queued: false, orderId: 42 };
  });
  assert.equal(
    (await handler.submit(request({}, { Origin: "https://evil.example" })))
      .status,
    403,
  );
  assert.equal((await handler.submit(request({ owner_id: 8 }))).status, 403);
  assert.equal(
    (
      await handler.submit(
        request({ items: [{ article_id: 1, quantity: -1 }] }),
      )
    ).status,
    422,
  );
  assert.equal(calls, 0);
  assert.equal((await handler.submit(request())).status, 200);
  assert.equal(calls, 1);
});

test("the shared order list only returns the authenticated server's orders", async () => {
  const handler = createOfflineApi({
    session: async () => ({ kind: "authenticated", user, token: "test-only" }),
    catalog: async () => catalog,
    submit: async () => ({ ok: true, queued: false, orderId: 42 }),
    orders: async () => [
      { id: 1, server_id: 7 },
      { id: 2, server_id: 8 },
    ],
  });
  const response = await handler.list();
  assert.equal(response.status, 200);
  assert.deepEqual(
    (await response.json()).orders.map((order) => order.id),
    [1],
  );
});

test("the normal order form transport retains uncertain submissions and distinguishes refusals", async () => {
  const original = globalThis.fetch;
  try {
    globalThis.fetch = async () => new Response("Unavailable", { status: 503 });
    assert.equal((await submitOrderRequest({})).queued, true);
    globalThis.fetch = async () =>
      Response.json(
        { ok: false, reason: "forbidden", message: "Compte inactif" },
        { status: 403 },
      );
    assert.deepEqual(await submitOrderRequest({}), {
      ok: false,
      reason: "forbidden",
      message: "Compte inactif",
    });
    globalThis.fetch = async () =>
      Response.json({ ok: true, queued: false, orderId: 42 });
    assert.equal((await submitOrderRequest({})).orderId, 42);
    globalThis.fetch = async () => Response.json({ ok: true, queued: false });
    assert.equal((await submitOrderRequest({})).queued, true);
  } finally {
    globalThis.fetch = original;
  }
});
