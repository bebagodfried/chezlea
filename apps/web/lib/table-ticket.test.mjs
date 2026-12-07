import assert from "node:assert/strict";
import { test } from "node:test";
import { runInNewContext } from "node:vm";
import { renderTableTicket, selectTableTicketOrders } from "./table-ticket.ts";

const order = {
  id: 1,
  table_id: 4,
  table: "Terrasse",
  server_id: 7,
  server: { name: "Alice", username: "alice", id: 7 },
  status: "pending",
  total: 1500,
  solde: "1000",
  created_at: "2026-12-07T12:00:00",
  items: [
    { id: 1, name: "BEKERS", price: 1500, quantity: 1, status: "pending" },
    {
      id: 2,
      name: "ARTICLE ANNULÉ",
      price: 500,
      quantity: 1,
      status: "cancelled",
    },
  ],
};

test("table tickets contain only the server's selected, non-cancelled orders", () => {
  const orders = [
    order,
    { ...order, id: 2 },
    { ...order, id: 3, server_id: 8 },
    { ...order, id: 4, status: "cancelled" },
    { ...order, id: 5, table_id: 5 },
  ];
  assert.deepEqual(
    selectTableTicketOrders(orders, 7, { table: "4" }).map((o) => o.id),
    [1, 2],
  );
  assert.deepEqual(
    selectTableTicketOrders(orders, 7, { order: "2" }).map((o) => o.id),
    [2],
  );
  for (const selection of [
    {},
    { table: "4", order: "1" },
    { table: "0" },
    { order: "1&table=5" },
  ])
    assert.deepEqual(selectTableTicketOrders(orders, 7, selection), []);
  assert.deepEqual(selectTableTicketOrders(orders, 8, { order: "1" }), []);
});

test("ticket escapes names, excludes cancelled lines and shows the outstanding balance", () => {
  const html = renderTableTicket(
    [
      {
        ...order,
        table: '<script>alert("x")</script>',
        items: [
          { ...order.items[0], name: '<img src=x onerror="alert(1)">' },
          order.items[1],
        ],
      },
    ],
    "test-nonce",
  );
  assert.ok(html.includes("&lt;script&gt;"));
  assert.ok(html.includes("&lt;img"));
  assert.ok(!html.includes("<img"));
  assert.ok(!html.includes("ARTICLE ANNULÉ"));
  assert.ok(html.includes("Reste à payer : 1000 XOF"));
  assert.ok(html.includes("Serveur : Alice · #7"));
  assert.ok(html.includes("ne vaut pas reçu de paiement"));
});

test("ticket prints once at load, supports reprint and never doubles a failed native print", async () => {
  for (const native of [false, true]) {
    const html = renderTableTicket([order], "test-nonce");
    const script = html.match(
      /<script nonce="test-nonce">([\s\S]*?)<\/script>/,
    )[1];
    const events = {};
    const notice = { hidden: true, textContent: "" };
    let browserPrints = 0;
    let nativePrints = 0;
    runInNewContext(script, {
      document: {
        getElementById: (id) =>
          id === "print-error"
            ? notice
            : {
                addEventListener: (_, cb) => {
                  events.click = cb;
                },
              },
      },
      window: {
        print: () => browserPrints++,
        addEventListener: (_, cb, options) => {
          assert.equal(options.once, true);
          events.load = cb;
        },
        chezleaDesktop: native
          ? {
              printTicket: async () => {
                nativePrints++;
                return { ok: false, message: "Vérifiez l’imprimante" };
              },
            }
          : undefined,
      },
    });
    await events.load();
    await events.click();
    assert.equal(browserPrints, native ? 0 : 2);
    assert.equal(nativePrints, native ? 2 : 0);
    if (native) {
      assert.equal(notice.hidden, false);
      assert.equal(notice.textContent, "Vérifiez l’imprimante");
    }
  }
});
