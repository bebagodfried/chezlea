import assert from "node:assert/strict";
import { test } from "node:test";
import { buildSalesCsv } from "./sales.ts";

test("CSV preserves separators, quotes, multiline text and zero stock", () => {
  assert.equal(
    buildSalesCsv(
      [
        { key: "name", label: "Article" },
        { key: "stock", label: "Stock" },
      ],
      [{ name: 'Pizza; "spéciale"\nGrand format', stock: 0 }],
    ),
    '"Article";"Stock"\r\n"Pizza; ""spéciale""\nGrand format";"0"',
  );
});

test("CSV neutralizes formulas and keeps negative refunds numeric", () => {
  const rows = [
    { value: "=HYPERLINK(1)" },
    { value: "+SUM(A1)" },
    { value: "@SUM(A1)" },
    { value: "-CMD()" },
    { value: "-25.25" },
    { value: null },
  ];
  assert.equal(
    buildSalesCsv([{ key: "value", label: "Valeur" }], rows),
    [
      '"Valeur"',
      '"\'=HYPERLINK(1)"',
      '"\'+SUM(A1)"',
      '"\'@SUM(A1)"',
      '"\'-CMD()"',
      '"-25.25"',
      '""',
    ].join("\r\n"),
  );
});
