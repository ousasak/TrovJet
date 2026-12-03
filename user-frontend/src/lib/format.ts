import type { Currency } from "../types/api.ts";

export const CAMBODIA_TIMEZONE = "Asia/Phnom_Penh";

export function formatUsd(amount: number): string {
  return `$${Number(amount || 0).toFixed(2)}`;
}

export function formatKhr(usd: number, khrRate = 4100): string {
  const riel = Math.round((Number(usd || 0) * khrRate) / 100) * 100;
  return `៛${riel.toLocaleString("en-US")}`;
}

export function formatMoney(usd: number, currency: Currency, khrRate = 4100): string {
  return currency === "KHR" ? formatKhr(usd, khrRate) : formatUsd(usd);
}

export function resolveMediaUrl(url: string | null | undefined, apiBaseUrl: string): string | null {
  if (!url) return null;
  if (/^https?:\/\//i.test(url)) return url;
  if (url.startsWith("/storage/") || url.startsWith("storage/")) {
    const origin = apiBaseUrl.replace(/\/api\/v1\/?$/, "");
    return `${origin}${url.startsWith("/") ? "" : "/"}${url}`;
  }
  return url;
}
