import type { Metadata } from "next";
import { PartnerView } from "@/components/partner/partner-view";

export const metadata: Metadata = {
  title: "Become a partner",
  description: "Partner with TrovJet and reach more customers across Cambodia.",
  alternates: { canonical: "/partner" },
};

export default function PartnerPage() {
  return <PartnerView />;
}
