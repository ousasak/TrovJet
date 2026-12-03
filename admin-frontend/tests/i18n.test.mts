import assert from "node:assert/strict";
import test from "node:test";
import { translate, translations } from "../src/lib/i18n.ts";

test("km and en dictionaries have identical key sets and non-empty strings", () => {
  const kmKeys = Object.keys(translations.km).sort();
  const enKeys = Object.keys(translations.en).sort();

  assert.deepEqual(enKeys, kmKeys);
  for (const key of kmKeys) {
    assert.ok(translations.km[key as keyof typeof translations.km].trim().length > 0, `Empty km: ${key}`);
    assert.ok(translations.en[key as keyof typeof translations.en].trim().length > 0, `Empty en: ${key}`);
  }
});

test("translate resolves locale-specific copy", () => {
  assert.equal(translate("en", "common.save"), "Save Changes");
  assert.equal(translate("km", "common.save"), "រក្សាទុក");
});
