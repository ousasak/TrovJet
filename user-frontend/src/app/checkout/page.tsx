import type { Metadata } from "next";
import { CheckoutHeading, CheckoutView } from "@/components/checkout/checkout-view";

export const metadata: Metadata = { title: "Checkout", robots: { index: false } };

export default function CheckoutPage() {
  return (
    <div className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
      <CheckoutHeading />
      <CheckoutView />
    </div>
  );
}
