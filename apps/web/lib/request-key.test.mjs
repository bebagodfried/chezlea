import assert from "node:assert/strict";
import { webcrypto } from "node:crypto";
import { test } from "node:test";
import { createRequestKey } from "./request-key.ts";

test("uses native secure UUIDs when available", () => {
  const source = {
    randomUUID: () => "b23d653e-e555-43ad-8b03-8fa5a9585839",
    getRandomValues: () => {
      throw new Error("unexpected fallback");
    },
  };
  assert.equal(createRequestKey(source), source.randomUUID());
});

test("creates valid distinct v4 keys on LAN browsers without randomUUID", () => {
  const source = { getRandomValues: webcrypto.getRandomValues.bind(webcrypto) };
  const keys = new Set(
    Array.from({ length: 100 }, () => createRequestKey(source)),
  );
  assert.equal(keys.size, 100);
  for (const key of keys)
    assert.match(
      key,
      /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
    );
});

test("fails explicitly when secure randomness is unavailable", () => {
  assert.throws(() => createRequestKey({}), /sécuriser/);
});
