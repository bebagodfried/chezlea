import assert from "node:assert/strict";
import { test } from "node:test";
import { stockAlertLevel } from "./stock-alerts.ts";

test("stock alerts distinguish thresholds, rupture, and untracked articles", () => {
  for (const [stock, threshold, level] of [
    [null, 5, null],
    [6, 5, null],
    [5, 5, "low"],
    [1, 5, "low"],
    [0, 5, "out"],
    [1, 0, null],
    [0, 0, "out"],
    [-1, 0, "out"],
    [12, 15, "low"],
    [12, 10, null],
  ])
    assert.equal(stockAlertLevel(stock, threshold), level);
});
