import assert from "node:assert/strict";
import test from "node:test";
import { formatKhr, formatUsd, resolveMediaUrl } from "../src/lib/format.ts";

test("formatUsd formats numbers with 2 decimals", () => {
  assert.equal(formatUsd(0), "$0.00");
  assert.equal(formatUsd(12.5), "$12.50");
});

test("formatKhr rounds to nearest 100 riel", () => {
  assert.equal(formatKhr(1, 4100), "4,100 ៛");
  assert.equal(formatKhr(2.5, 4100), "10,300 ៛");
});

test("resolveMediaUrl resolves relative paths against API origin", () => {
  assert.equal(resolveMediaUrl(null, "http://localhost:8007/api/v1"), null);
  assert.equal(
    resolveMediaUrl("/storage/foods/a.jpg", "http://localhost:8007/api/v1"),
    "http://localhost:8007/storage/foods/a.jpg"
  );
  assert.equal(
    resolveMediaUrl("/brand/trovjet-mark.svg", "http://localhost:8007/api/v1"),
    "/brand/trovjet-mark.svg"
  );
});
