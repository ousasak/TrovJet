import { api } from "@/services/client";

export type PosKhqrGenerateResponse = {
  hasMerchantAccount: boolean;
  hasApiToken: boolean;
  configured: boolean;
  accountId: string | null;
  accountInformation: string | null;
  acquiringBank: string | null;
  bankName: string;
  merchantName: string;
  merchantCity: string;
  mobileNumber: string | null;
  terminalLabel: string;
  qr: string | null;
  md5: string | null;
  amount: number;
  currency: "USD" | "KHR";
  billNumber: string;
  expiresAt: string;
};

export type PosKhqrCheckResponse = {
  isPaid: boolean;
  configured: boolean;
  status: string;
  providerTransactionId: string | null;
  amount: number | null;
  currency: string | null;
  fromAccountId: string | null;
  reason: string | null;
};

export async function generatePosKhqr(payload: {
  amount: number;
  currency?: "USD" | "KHR";
  billNumber?: string;
}): Promise<PosKhqrGenerateResponse> {
  const res = await api.post<PosKhqrGenerateResponse>("/pos/khqr/generate", {
    amount: payload.amount,
    currency: payload.currency ?? "USD",
    bill_number: payload.billNumber,
  });
  return res.data;
}

export async function checkPosKhqrStatus(md5: string): Promise<PosKhqrCheckResponse> {
  const res = await api.post<PosKhqrCheckResponse>("/pos/khqr/check", { md5 });
  return res.data;
}
