import assert from "node:assert/strict";
import test from "node:test";
import { ApiClientError, formatSafeApiError } from "../src/lib/error-info.ts";

test("formatSafeApiError redacts SQL/stack errors and 500s", () => {
  const safe500 = formatSafeApiError("SQLSTATE[42P01]: Undefined table", 500, "DB_ERR", "req-1");
  assert.equal(safe500, "Server error [DB_ERR · req-1]");

  const safe400Leaky = formatSafeApiError(
    "PDOException in /app/vendor/laravel/framework/foo.php:42",
    400
  );
  assert.equal(safe400Leaky, "Request error [ERR_400]");
});

test("formatSafeApiError keeps safe 4xx validation messages", () => {
  assert.equal(formatSafeApiError("Invalid coupon code", 422), "Invalid coupon code");
});

test("ApiClientError preserves status, code, errorId, and field errors", () => {
  const err = new ApiClientError("Validation failed", 422, { name: ["Required"] }, "VAL_ERR", "id-9");
  assert.equal(err.status, 422);
  assert.equal(err.code, "VAL_ERR");
  assert.equal(err.errorId, "id-9");
  assert.deepEqual(err.errors, { name: ["Required"] });
});
