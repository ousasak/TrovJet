import type { PaymentMethod } from "../types/index.ts";

const DIGITAL_QR_METHODS = new Set<PaymentMethod>(["khqr", "aba", "acleda", "wing"]);

/**
 * Collapse KHQR, ABA, ACLEDA, and Wing into a single universal KHQR scan option for POS checkout.
 */
export function dedupePosPaymentMethods(methods: PaymentMethod[]): PaymentMethod[] {
  const hasCash = methods.includes("cash");
  const hasDigitalQr = methods.some((method) => DIGITAL_QR_METHODS.has(method));
  const result: PaymentMethod[] = [];
  if (hasCash) result.push("cash");
  if (hasDigitalQr) result.push("khqr");
  return result.length > 0 ? result : ["cash"];
}
