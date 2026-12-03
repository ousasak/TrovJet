import assert from "node:assert/strict";
import test from "node:test";
import { formatKhr, formatMoney, formatUsd, resolveMediaUrl } from "../src/lib/format.ts";

test("formatUsd and formatKhr format dual currency cleanly", () => {
  assert.equal(formatUsd(12.5), "$12.50");
  assert.equal(formatKhr(1, 4100), "៛4,100");
  assert.equal(formatMoney(2.5, "USD", 4100), "$2.50");
  assert.equal(formatMoney(2.5, "KHR", 4100), "៛10,300");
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
