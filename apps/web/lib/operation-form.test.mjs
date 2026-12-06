import assert from "node:assert/strict";
import { webcrypto } from "node:crypto";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { runInNewContext } from "node:vm";
import ts from "typescript";
import { createRequestKey } from "./request-key.ts";

function paymentForm(mutateOperation, callbacks = {}) {
  let transition;
  const results = [];
  const refreshes = [];
  const source = readFileSync(
    new URL("../components/workspace/operation-form.tsx", import.meta.url),
    "utf8",
  );
  const exports = {};
  const dependencies = {
    "react/jsx-runtime": {
      jsx: (type, props) => ({ type, props }),
      jsxs: (type, props) => ({ type, props }),
    },
    react: {
      useRef: (current) => ({ current }),
      useState: () => [null, (value) => results.push(value)],
      startTransition: (action) => {
        transition = action();
      },
    },
    "next/navigation": {
      useRouter: () => ({ refresh: () => refreshes.push(true) }),
    },
    "@/app/actions/operations": { mutateOperation },
    "@/components/ui/alert": { Alert: "alert" },
    "@/components/ui/button": { Button: "button" },
    "@/lib/request-key": {
      createRequestKey: () =>
        createRequestKey({
          getRandomValues: webcrypto.getRandomValues.bind(webcrypto),
        }),
    },
  };
  runInNewContext(
    ts.transpileModule(source, {
      compilerOptions: {
        module: ts.ModuleKind.CommonJS,
        jsx: ts.JsxEmit.ReactJSX,
      },
    }).outputText,
    {
      exports,
      require: (name) => {
        assert.ok(name in dependencies, name);
        return dependencies[name];
      },
      FormData: class extends FormData {
        constructor(entries) {
          super();
          for (const [key, value] of entries) this.append(key, value);
        }
      },
    },
  );
  const form = exports.OperationForm({
    kind: "payment",
    label: "Encaisser",
    children: null,
    ...callbacks,
  });
  return {
    results,
    refreshes,
    async submit(amount = "500") {
      form.props.onSubmit({
        preventDefault() {},
        currentTarget: [["montant", amount]],
      });
      await transition;
    },
  };
}

test("LAN payments reuse the request key after an uncertain response and reset it after confirmation", async () => {
  const keys = [];
  const form = paymentForm(async (_kind, data) => {
    keys.push(data.get("cle_idempotence"));
    if (keys.length === 1) throw new Error("connection lost after payment");
    return { ok: true, id: 42, message: "Enregistré" };
  });
  await form.submit();
  await form.submit();
  await form.submit();
  assert.match(keys[0], /^[0-9a-f-]{36}$/);
  assert.equal(keys[0], keys[1]);
  assert.notEqual(keys[1], keys[2]);
  assert.equal(form.refreshes.length, 2);
});

test("printing setup failures do not block or duplicate a payment", async () => {
  let payments = 0;
  let receipt;
  const form = paymentForm(
    async () => {
      payments++;
      return { ok: true, id: 42, message: "Enregistré" };
    },
    {
      onStart() {
        throw new Error("popup restricted");
      },
      onSuccess(id) {
        receipt = id;
      },
    },
  );
  await form.submit();
  assert.equal(payments, 1);
  assert.equal(receipt, 42);
});
