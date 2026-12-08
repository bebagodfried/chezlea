import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { runInNewContext } from "node:vm";

const source = readFileSync(
  new URL("../public/network-printing.js", import.meta.url),
  "utf8",
);
function client(fetch) {
  const notice = { textContent: "", hidden: true, appendChild() {} };
  const button = { disabled: false };
  const context = {
    window: {},
    document: {
      getElementById: () => notice,
      querySelectorAll: () => [button],
      createElement: () => ({}),
    },
    fetch,
  };
  runInNewContext(source, context);
  return {
    request: context.window.ChezLeaNetworkPrinting.request,
    notice,
    button,
  };
}
test("simultaneous requests share one submission and expose independent destination states", async () => {
  let resolve;
  let calls = 0;
  const c = client(async (url, options) => {
    calls++;
    assert.equal(url, "/printing/request");
    assert.equal(options.method, "POST");
    return new Promise((finish) => {
      resolve = finish;
    });
  });
  const a = c.request({ type: "receipt", id: 1 });
  const b = c.request({ type: "receipt", id: 1 });
  assert.equal(a, b);
  assert.equal(calls, 1);
  assert.equal(c.button.disabled, true);
  resolve({
    ok: true,
    json: async () => ({
      jobs: [
        { destination: "cuisine", status: "sent" },
        { destination: "caisse", status: "uncertain" },
      ],
    }),
  });
  assert.equal(await a, true);
  assert.match(c.notice.textContent, /Cuisine : transmis/);
  assert.match(c.notice.textContent, /Caisse : résultat incertain/);
  assert.equal(c.button.disabled, false);
});
test("network and authorization errors never trigger a fallback print and permit deliberate retry", async () => {
  let count = 0;
  const c = client(async () => {
    count++;
    if (count === 1) throw new Error("Réseau coupé");
    return { ok: false, json: async () => ({ message: "Accès refusé" }) };
  });
  assert.equal(await c.request({ type: "receipt", id: 1 }), false);
  assert.match(c.notice.textContent, /Aucun autre mode/);
  assert.equal(await c.request({ type: "receipt", id: 1 }), false);
  assert.equal(count, 2);
  assert.equal(c.button.disabled, false);
  assert.match(c.notice.textContent, /Accès refusé/);
});
for (const name of ["bon-preparation", "recu-caisse"]) {
  test(`${name} delegates to the central queue instead of browser or desktop printing`, async () => {
    const blade = readFileSync(
      new URL(
        `../../api/resources/views/print/${name}.blade.php`,
        import.meta.url,
      ),
      "utf8",
    );
    const script = blade.match(/<script nonce="[^"]+">([\s\S]*?)<\/script>/)[1];
    let network = 0;
    let browser = 0;
    let desktop = 0;
    const listeners = {};
    const documentRef = {
      type: name === "bon-preparation" ? "preparation" : "receipt",
      id: 5,
    };
    runInNewContext(script, {
      document: {
        body: {
          dataset: {
            printTransport: "network",
            printDocument: JSON.stringify(documentRef),
          },
        },
        getElementById: () => ({
          addEventListener: (event, callback) => {
            listeners[event] = callback;
          },
        }),
      },
      window: {
        ChezLeaNetworkPrinting: {
          request: async (ref) => {
            assert.equal(ref.id, 5);
            network++;
          },
        },
        print: () => browser++,
        chezleaDesktop: { printTicket: () => desktop++ },
        addEventListener: (event, callback) => {
          listeners[event] = callback;
        },
      },
    });
    await listeners.load();
    assert.equal(network, 1);
    assert.equal(browser, 0);
    assert.equal(desktop, 0);
  });
}
