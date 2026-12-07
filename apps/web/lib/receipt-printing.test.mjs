import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { runInNewContext } from "node:vm";
import { prepareOrderPrint, prepareReceiptPrint } from "./receipt-printing.ts";

function receiptTab() {
  const calls = [];
  const tab = {
    opener: {},
    closed: false,
    document: { title: "", body: { textContent: "" } },
    location: { replace: (url) => calls.push(url) },
    close() {
      this.closed = true;
    },
  };
  return { tab, calls };
}

test("reserve the tab synchronously and navigate only after payment confirmation", () => {
  const { tab, calls } = receiptTab();
  let opened = false;
  const print = prepareReceiptPrint(() => {
    opened = true;
    return tab;
  });
  assert.equal(opened, true);
  assert.equal(tab.opener, null);
  assert.deepEqual(calls, []);
  assert.equal(print.complete(42), true);
  assert.deepEqual(calls, ["/caisse/recu/42"]);
  assert.equal(print.complete(42), false);
  assert.equal(calls.length, 1);
});

test("failed or uncertain payments close the blank tab without printing", () => {
  for (const id of [undefined, 0, -1, NaN, 1.2]) {
    const { tab, calls } = receiptTab();
    assert.equal(prepareReceiptPrint(() => tab).complete(id), false);
    assert.equal(tab.closed, true);
    assert.deepEqual(calls, []);
  }
});

test("popup blocking and manually closed tabs keep manual receipt access possible", () => {
  assert.equal(prepareReceiptPrint(() => null).complete(1), false);
  assert.equal(
    prepareReceiptPrint(() => {
      throw new Error("blocked");
    }).complete(1),
    false,
  );
  const { tab, calls } = receiptTab();
  const print = prepareReceiptPrint(() => tab);
  tab.closed = true;
  assert.equal(print.complete(1), false);
  assert.deepEqual(calls, []);
});

for (const filename of ["recu-caisse", "bon-preparation"]) {
  test(`${filename} prints once when loaded and permits a manual reprint`, () => {
    const view = readFileSync(
      new URL(
        `../../api/resources/views/print/${filename}.blade.php`,
        import.meta.url,
      ),
      "utf8",
    );
    const script = view.match(/<script nonce="[^"]+">([\s\S]*?)<\/script>/)[1];
    const listeners = {};
    let prints = 0;
    runInNewContext(script, {
      document: {
        getElementById: () => ({
          addEventListener: (event, fn) => {
            listeners[event] = fn;
          },
        }),
      },
      window: {
        print: () => {
          prints++;
        },
        addEventListener: (event, fn, options) => {
          assert.equal(options.once, true);
          listeners[event] = fn;
        },
      },
    });
    assert.equal(prints, 0);
    listeners.load();
    assert.equal(prints, 1);
    listeners.click();
    assert.equal(prints, 2);
  });
}

test("restricted print windows never turn confirmed payments into errors", () => {
  const { tab } = receiptTab();
  tab.close = () => {
    throw new Error("restricted");
  };
  tab.location.replace = () => {
    throw new Error("restricted");
  };
  assert.equal(prepareReceiptPrint(() => tab).complete(42), false);
  Object.defineProperty(tab, "document", {
    get() {
      throw new Error("restricted");
    },
  });
  assert.equal(prepareReceiptPrint(() => tab).complete(42), false);
});

test("order validation opens the two documents only after confirmation", () => {
  const { tab, calls } = receiptTab();
  const print = prepareOrderPrint(() => tab);
  assert.deepEqual(calls, []);
  const href = "/orders/bons/12/b23d653e-e555-43ad-8b03-8fa5a9585839";
  assert.equal(print.complete(href), true);
  assert.deepEqual(calls, [href]);
  assert.equal(print.complete(href), false);
});

test("queued or refused orders close the print window without printing", () => {
  for (const href of [undefined, "https://example.com", "/caisse/recu/42"]) {
    const { tab, calls } = receiptTab();
    assert.equal(prepareOrderPrint(() => tab).complete(href), false);
    assert.equal(tab.closed, true);
    assert.deepEqual(calls, []);
  }
  assert.equal(prepareOrderPrint(() => null).complete(), false);
});

for (const filename of ["recu-caisse", "bon-preparation"]) {
  test(`${filename} uses native printing once and shows errors without a second print`, async () => {
    const view = readFileSync(
      new URL(
        `../../api/resources/views/print/${filename}.blade.php`,
        import.meta.url,
      ),
      "utf8",
    );
    const script = view.match(/<script nonce="[^"]+">([\s\S]*?)<\/script>/)[1];
    const listeners = {};
    const notice = { hidden: true, textContent: "" };
    let nativePrints = 0;
    let browserPrints = 0;
    let failed = false;
    runInNewContext(script, {
      document: {
        getElementById: (id) =>
          id === "print-error"
            ? notice
            : {
                addEventListener: (event, fn) => {
                  listeners[event] = fn;
                },
              },
      },
      window: {
        chezleaDesktop: {
          printTicket: async () => {
            nativePrints++;
            return failed
              ? { ok: false, message: "Imprimante indisponible" }
              : { ok: true };
          },
        },
        print: () => browserPrints++,
        addEventListener: (event, fn) => {
          listeners[event] = fn;
        },
      },
    });
    await listeners.load();
    assert.equal(nativePrints, 1);
    assert.equal(browserPrints, 0);
    failed = true;
    await listeners.click();
    assert.equal(nativePrints, 2);
    assert.equal(browserPrints, 0);
    assert.equal(notice.hidden, false);
    assert.equal(notice.textContent, "Imprimante indisponible");
  });
}
