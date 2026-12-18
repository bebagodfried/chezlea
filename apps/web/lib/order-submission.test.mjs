import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { runInNewContext } from "node:vm";
import ts from "typescript";

function orderAction(response) {
  const exports = {};
  const invalidated = [];
  const calls = [];
  const dependencies = {
    "next/cache": { revalidatePath: (path) => invalidated.push(path) },
    "@/lib/session": { getAccessToken: async () => "test-token" },
    "@/lib/api": {
      apiFetch: async (path, options) => {
        calls.push({ path, options });
        return response;
      },
    },
  };
  const source = readFileSync(
    new URL("../app/actions/orders.ts", import.meta.url),
    "utf8",
  );
  runInNewContext(
    ts.transpileModule(source, {
      compilerOptions: { module: ts.ModuleKind.CommonJS },
    }).outputText,
    {
      exports,
      require: (name) => {
        assert.ok(name in dependencies, name);
        return dependencies[name];
      },
    },
  );
  return { submit: exports.submitOrderAction, calls, invalidated };
}
const payload = {
  owner_id: 1,
  cle_idempotence: "b23d653e-e555-43ad-8b03-8fa5a9585839",
  type: "a_emporter",
  table_id: null,
  commentaire: null,
  items: [{ article_id: 1, quantity: 2, name: "Plat", price: 1000 }],
};

test("new order returns the initial batch print link and refreshes kitchen", async () => {
  const action = orderAction({
    ok: true,
    data: {
      id: 10,
      preparations: [{ id: 20, numero: 1, print_key: payload.cle_idempotence }],
    },
  });
  const result = await action.submit(payload);
  assert.equal(result.orderId, 10);
  assert.equal(result.printHref, `/orders/bons/20/${payload.cle_idempotence}`);
  assert.deepEqual(action.invalidated, ["/orders", "/kitchen"]);
  assert.equal(
    action.calls[0].options.body.cle_idempotence,
    payload.cle_idempotence,
  );
});

test("complement returns only its new batch documents", async () => {
  const action = orderAction({
    ok: true,
    data: { id: 21, print_key: payload.cle_idempotence },
  });
  const result = await action.submit({ ...payload, order_id: 10 });
  assert.equal(result.orderId, 10);
  assert.equal(result.printHref, `/orders/bons/21/${payload.cle_idempotence}`);
  assert.equal(action.calls[0].path, "/orders/10/complements");
});

test("an occupied table is reported as unavailable without a print link", async () => {
  const action = orderAction({
    ok: false,
    status: 422,
    errors: {
      table_id: ["Cette table est déjà occupée. Sélectionnez une autre table."],
    },
    message: "Contenu non traitable",
  });
  const result = await action.submit(payload);
  assert.equal(result.ok, false);
  assert.equal(result.reason, "table_unavailable");
  assert.equal(
    result.message,
    "Cette table est déjà occupée. Sélectionnez une autre table.",
  );
  assert.equal(result.printHref, undefined);
  assert.deepEqual(action.invalidated, []);
});

test("unconfirmed and refused orders never receive a print link", async () => {
  for (const response of [
    { ok: false, status: 503 },
    { ok: false, status: 422, message: "Stock insuffisant" },
  ]) {
    const action = orderAction(response);
    const result = await action.submit(payload);
    assert.equal(result.printHref, undefined);
    assert.deepEqual(action.invalidated, []);
    assert.equal(result.ok, response.status === 503);
  }
});
