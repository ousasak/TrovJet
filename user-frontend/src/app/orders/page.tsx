import type { Metadata } from "next";
import { OrdersHeading, OrdersList } from "@/components/orders/orders-list";

export const metadata: Metadata = { title: "My orders", robots: { index: false } };

export default function OrdersPage() {
  return (
    <div className="mx-auto max-w-3xl px-4 py-8 sm:px-6">
      <OrdersHeading />
      <OrdersList />
    </div>
  );
}
