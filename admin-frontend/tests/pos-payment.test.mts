import assert from "node:assert/strict";
import test from "node:test";
import { dedupePosPaymentMethods } from "../src/lib/pos-payment.ts";

test("dedupePosPaymentMethods collapses KHQR, ABA, ACLEDA, and Wing into a single khqr option", () => {
  assert.deepEqual(dedupePosPaymentMethods(["cash", "khqr", "aba"]), ["cash", "khqr"]);
  assert.deepEqual(dedupePosPaymentMethods(["cash", "aba", "acleda", "wing"]), ["cash", "khqr"]);
  assert.deepEqual(dedupePosPaymentMethods(["aba"]), ["khqr"]);
  assert.deepEqual(dedupePosPaymentMethods([]), ["cash"]);
});
