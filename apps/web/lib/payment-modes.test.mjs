import assert from "node:assert/strict";
import { test } from "node:test";
import { paymentModeLabels, paymentModes } from "./operations.ts";

test("offers four settlement modes while labeling legacy ledger records", () => {
  assert.deepEqual(paymentModes, {
    especes: "Espèce",
    tmoney: "Tmoney",
    flooz: "Flooz",
    carte: "Carte bancaire",
  });
  assert.equal(paymentModeLabels.mobile_money, "Mobile Money (ancien)");
  assert.equal(paymentModeLabels.autre, "Autre (ancien)");
});
