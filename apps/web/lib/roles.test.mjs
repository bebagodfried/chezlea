import assert from "node:assert/strict";
import { test } from "node:test";
import { canCreateOrders, canManageCash, getHomePath } from "./roles.ts";

test("a retired kitchen profile has no operational landing page or creation rights", () => {
  assert.equal(getHomePath(["cuisine"]), "/account");
  assert.equal(canCreateOrders(["cuisine"]), false);
  assert.equal(canManageCash(["cuisine"]), false);
});

test("active roles retain their landing pages", () => {
  for (const [role, path] of Object.entries({
    admin: "/dashboard",
    superviseur: "/inventory",
    serveur: "/orders",
    caissier: "/caisse",
  }))
    assert.equal(getHomePath([role]), path);
});
