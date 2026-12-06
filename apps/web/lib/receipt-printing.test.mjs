import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { runInNewContext } from "node:vm";
import { prepareReceiptPrint } from "./receipt-printing.ts";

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

test("receipt requests printing once when loaded and still permits a manual reprint", () => {
  const view = readFileSync(
    new URL(
      "../../api/resources/views/print/recu-caisse.blade.php",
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
